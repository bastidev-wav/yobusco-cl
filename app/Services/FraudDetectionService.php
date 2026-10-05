<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Enums\ListingType;
use Config\Moderation;
use Config\Platform;

/**
 * Antifraude de publicaciones: precios sospechosos, duplicados, spam/enlaces, cuentas
 * nuevas publicando en ráfaga, intentos de sacar al usuario de la plataforma y reincidencia.
 * Devuelve un puntaje de riesgo (0-100) y banderas legibles; no bloquea por sí solo: un
 * puntaje alto envía la publicación a revisión manual.
 */
class FraudDetectionService
{
    public function __construct(
        private readonly ?Moderation $moderation = null,
        private readonly ?Platform $platform = null,
    ) {
    }

    /**
     * @param array{score?: int, flags?: list<array<string, mixed>>} $textResult resultado de TextModerationService
     *
     * @return array{score: int, flags: list<array{code: string, label: string, weight: int}>}
     */
    public function assess(Listing $listing, array $textResult = []): array
    {
        $flags = [];
        $score = 0;
        $add   = static function (string $code, string $label, int $weight) use (&$flags, &$score): void {
            $flags[] = ['code' => $code, 'label' => $label, 'weight' => $weight];
            $score  += $weight;
        };

        // 1) Precio anómalo respecto a la categoría.
        $priceFlag = $this->priceAnomaly($listing);
        if ($priceFlag !== null) {
            $add($priceFlag['code'], $priceFlag['label'], $priceFlag['weight']);
        }

        // 2) Contenido duplicado.
        if (! empty($listing->content_hash)) {
            $own = db_connect()->table('listings')->where('content_hash', $listing->content_hash)->where('user_id', $listing->user_id)
                ->where('id !=', $listing->id)->whereIn('status', ['pending', 'published', 'paused'])->where('deleted_at', null)->countAllResults();
            if ($own > 0) {
                $add('duplicate_own', 'Publicación duplicada de la misma cuenta', 25);
            }

            $others = db_connect()->table('listings')->where('content_hash', $listing->content_hash)->where('user_id !=', $listing->user_id)
                ->whereIn('status', ['pending', 'published', 'paused'])->where('deleted_at', null)->countAllResults();
            if ($others > 0) {
                $add('duplicate_other_user', 'El mismo texto aparece en publicaciones de otras cuentas', 35);
            }
        }

        // 3) Cuenta nueva publicando mucho.
        $user = db_connect()->table('users')->select('created_at, email_verified_at, phone_verified_at')->where('id', $listing->user_id)->get()->getRowArray();
        if ($user !== null) {
            $ageDays = (time() - strtotime((string) $user['created_at'])) / 86400;
            $limit   = (int) service('settings')->get('listing.max_per_day_new_accounts', $this->platform()->newAccountDailyListings);

            if ($ageDays < $this->platform()->newAccountDays) {
                $today = db_connect()->table('listings')->where('user_id', $listing->user_id)
                    ->where('created_at >=', date('Y-m-d 00:00:00'))->where('status !=', 'draft')->countAllResults();
                $add('new_account', 'Cuenta nueva', 8);

                if ($today >= $limit) {
                    $add('new_account_burst', 'Cuenta nueva publicando muchas veces en un día', 30);
                }
            }

            if (empty($user['email_verified_at'])) {
                $add('email_unverified', 'Correo sin verificar', 8);
            }
            if (empty($user['phone_verified_at']) && $ageDays < 30) {
                $add('phone_unverified', 'Teléfono sin verificar', 4);
            }
        }

        // 4) Señales del texto (estafas, fuera de plataforma, enlaces).
        foreach ($textResult['flags'] ?? [] as $flag) {
            if (in_array($flag['code'], ['scam', 'off_platform', 'suspicious_link', 'prohibited'], true)) {
                $add('text_' . $flag['code'], (string) $flag['label'], min((int) $flag['weight'], 30));
            }
        }

        // 5) Reincidencia: rechazos recientes.
        $rejected = db_connect()->table('listings')->where('user_id', $listing->user_id)->where('status', 'rejected')
            ->where('updated_at >=', now_db(-30 * 86400))->countAllResults();
        if ($rejected >= 3) {
            $add('repeat_rejections', 'Varias publicaciones rechazadas en los últimos 30 días', 20);
        }

        return ['score' => min($score, 100), 'flags' => $flags];
    }

    /**
     * Mediana de precios de publicaciones similares (misma categoría y tipo).
     *
     * @return array{code: string, label: string, weight: int}|null
     */
    private function priceAnomaly(Listing $listing): ?array
    {
        $type = $listing->typeEnum();
        if ($type === ListingType::REQUEST || $type === ListingType::JOB || $listing->price_clp === null || $listing->price_mode === 'free' || $listing->price_mode === 'on_request') {
            return null;
        }

        $config = $this->moderation();
        $builder = db_connect()->table('listings')->select('price_clp')->where('status', 'published')->where('price_clp >', 0)
            ->where('type', $listing->type)->where('id !=', $listing->id)->where('deleted_at', null);

        if ($listing->subcategory_id !== null) {
            $builder->where('subcategory_id', $listing->subcategory_id);
        } elseif ($listing->category_id !== null) {
            $builder->where('category_id', $listing->category_id);
        } else {
            return null;
        }

        $prices = array_map('intval', array_column($builder->orderBy('id', 'DESC')->limit(300)->get()->getResultArray(), 'price_clp'));
        if (count($prices) < $config->minPricePeers) {
            return null;
        }

        sort($prices);
        $count  = count($prices);
        $median = $count % 2 === 1 ? $prices[intdiv($count, 2)] : (int) (($prices[$count / 2 - 1] + $prices[$count / 2]) / 2);

        if ($median > 0 && $listing->price_clp < $median * $config->lowPriceRatio) {
            return ['code' => 'price_too_low', 'label' => 'Precio muy inferior al habitual en esta categoría', 'weight' => 28];
        }

        if ($median > 0 && $listing->price_clp > $median * 25) {
            return ['code' => 'price_too_high', 'label' => 'Precio extremadamente superior al habitual', 'weight' => 10];
        }

        return null;
    }

    /**
     * Advertencias que se muestran en la publicación (comprador/solicitante).
     *
     * @return list<string>
     */
    public function warningsFor(Listing $listing): array
    {
        $warnings = [$this->moderation()->safetyWarning];

        $flags = $listing->moderation_flags ?? [];
        foreach ($flags as $flag) {
            if (in_array($flag['code'] ?? '', ['price_too_low', 'text_scam'], true)) {
                $warnings[] = 'El precio o el texto de esta publicación tiene señales inusuales. Verifica antes de pagar y usa siempre el chat de YoBusco.';
                break;
            }
        }

        return array_values(array_unique($warnings));
    }

    private function moderation(): Moderation
    {
        return $this->moderation ?? config(Moderation::class);
    }

    private function platform(): Platform
    {
        return $this->platform ?? config(Platform::class);
    }
}
