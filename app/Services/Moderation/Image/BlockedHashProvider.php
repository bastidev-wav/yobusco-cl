<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

use App\Enums\ModerationVerdict;
use App\Libraries\ImageHash;
use Config\Moderation;

/**
 * Proveedor "hash": memoria institucional de la plataforma.
 *
 *  - Coincidencia exacta (SHA-256) con una imagen bloqueada por moderación => BLOCKED.
 *  - Muy similar (hash perceptual) a una imagen bloqueada => MANUAL_REVIEW.
 *  - Imagen casi idéntica a otra subida por OTRO usuario (típico de fotos robadas en
 *    estafas) => SUSPICIOUS.
 *
 * La comparación perceptual revisa las últimas N imágenes; para volúmenes grandes conviene
 * moverla a un índice especializado (BK-tree, Redis o un servicio externo).
 */
class BlockedHashProvider implements ImageModerationInterface
{
    private const SCAN_LIMIT = 4000;

    public function __construct(private readonly ?Moderation $config = null)
    {
    }

    public function name(): string
    {
        return 'hash';
    }

    public function analyze(string $path, array $meta = []): ImageModerationResult
    {
        $db        = db_connect();
        $sha       = (string) ($meta['sha256'] ?? (is_file($path) ? hash_file('sha256', $path) : ''));
        $phash     = $meta['phash'] ?? null;
        $maxDist   = ($this->config ?? config(Moderation::class))->phashMaxDistance;
        $flags     = [];
        $verdict   = ModerationVerdict::SAFE;
        $score     = 0.0;

        if ($sha !== '' && $db->table('blocked_image_hashes')->where('sha256', $sha)->countAllResults() > 0) {
            return new ImageModerationResult(ModerationVerdict::BLOCKED, 100, [[
                'code' => 'known_blocked_image', 'label' => 'Imagen idéntica a una bloqueada anteriormente',
            ]], $this->name());
        }

        if (is_string($phash) && $phash !== '') {
            $blocked = $db->table('blocked_image_hashes')->select('phash')->where('phash IS NOT NULL', null, false)
                ->orderBy('id', 'DESC')->limit(self::SCAN_LIMIT)->get()->getResultArray();

            foreach ($blocked as $row) {
                if (ImageHash::distance($phash, (string) $row['phash']) <= $maxDist) {
                    $verdict = $verdict->worst(ModerationVerdict::MANUAL_REVIEW);
                    $score   = max($score, 85);
                    $flags[] = ['code' => 'similar_to_blocked', 'label' => 'Muy parecida a una imagen bloqueada'];
                    break;
                }
            }

            $others = $db->table('media_assets')->select('phash')
                ->where('phash IS NOT NULL', null, false)->where('kind', 'image')->where('deleted_at', null)
                ->where('owner_user_id !=', (int) ($meta['owner_id'] ?? 0))
                ->whereIn('moderation_status', ['safe', 'suspicious'])
                ->orderBy('id', 'DESC')->limit(self::SCAN_LIMIT)->get()->getResultArray();

            foreach ($others as $row) {
                if (ImageHash::distance($phash, (string) $row['phash']) <= 3) {
                    $verdict = $verdict->worst(ModerationVerdict::SUSPICIOUS);
                    $score   = max($score, 40);
                    $flags[] = ['code' => 'reused_image_other_user', 'label' => 'La misma imagen ya fue usada por otra cuenta'];
                    break;
                }
            }
        }

        return new ImageModerationResult($verdict, $score, $flags, $this->name());
    }
}
