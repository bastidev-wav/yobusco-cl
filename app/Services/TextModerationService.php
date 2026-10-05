<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Rut;
use App\Libraries\Text;
use Config\Moderation;

/**
 * Moderación de texto (reglas configurables en Config\Moderation).
 *
 * Detecta: spam, estafas, amenazas, contenido sexual, datos personales publicados,
 * lenguaje abusivo, intentos de sacar la conversación de la plataforma, enlaces
 * sospechosos y patrones de fraude. Devuelve un puntaje 0-100 y una decisión:
 * approve | review | reject. "reject" siempre es apelable (nunca borrado irreversible).
 */
class TextModerationService
{
    private const PHONE_REGEX = '/(?<![\d])(?:\+?\s?56[\s\-]?)?(?:9[\s\-.]?\d{4}[\s\-.]?\d{4}|[2-7]\d[\s\-.]?\d{3}[\s\-.]?\d{4})(?![\d])/';
    private const EMAIL_REGEX = '/[A-Za-z0-9._%+\-]+\s?(?:@|\[at\]|\(at\)| arroba )\s?[A-Za-z0-9.\-]+\s?(?:\.|\[dot\]| punto )\s?[A-Za-z]{2,}/iu';
    private const RUT_REGEX   = '/\b\d{1,2}\.?\d{3}\.?\d{3}\s?-\s?[\dkK]\b/';
    private const URL_REGEX   = '/(?:https?:\/\/|www\.)[^\s<>"\']+|\b[a-z0-9\-]+\.(?:com|cl|net|org|io|me|ly|co|xyz|top|click|site|link)\b(?:\/[^\s<>"\']*)?/i';

    public function __construct(private readonly ?Moderation $config = null)
    {
    }

    /**
     * @param array{public?: bool, allow_links?: bool} $options `public`: texto visible públicamente (aplica reglas de datos personales)
     *
     * @return array{score: int, decision: string, flags: list<array{code: string, label: string, weight: int, matches: list<string>}>, pii: array<string, list<string>>}
     */
    public function analyze(string $text, array $options = []): array
    {
        $config     = $this->config();
        $public     = $options['public'] ?? true;
        $normalized = preg_replace('/\s+/', ' ', Text::ascii($text)) ?? '';
        $flags      = [];
        $score      = 0;

        foreach ($config->textRules as $code => $rule) {
            $matches = [];
            foreach ($rule['terms'] as $term) {
                $pattern = '/(?<![a-z0-9])' . str_replace('\ ', '\s+', preg_quote(Text::ascii($term), '/')) . '(?![a-z0-9])/u';
                if (preg_match($pattern, $normalized) === 1) {
                    $matches[] = $term;
                }
            }

            if ($matches !== []) {
                $weight  = min($rule['weight'] * count($matches), $rule['cap']);
                $flags[] = ['code' => $code, 'label' => $rule['label'], 'weight' => $weight, 'matches' => $matches];
                $score  += $weight;
            }
        }

        $pii = $this->detectPii($text);
        if ($public) {
            foreach ($pii as $kind => $found) {
                if ($found !== []) {
                    $weight  = $config->piiWeights[$kind] ?? 5;
                    $flags[] = ['code' => 'pii_' . $kind, 'label' => 'Dato personal publicado (' . $this->piiLabel($kind) . ')', 'weight' => $weight, 'matches' => []];
                    $score  += $weight;
                }
            }
        }

        foreach ($this->suspiciousLinks($text, $config->suspiciousDomains) as $domain) {
            $flags[] = ['code' => 'suspicious_link', 'label' => 'Enlace sospechoso o acortado', 'weight' => 20, 'matches' => [$domain]];
            $score  += 20;
        }

        foreach ($this->styleSignals($text) as $signal) {
            $flags[] = $signal;
            $score  += $signal['weight'];
        }

        $score = min($score, 100);

        return [
            'score'    => $score,
            'decision' => $score >= $config->textRejectThreshold ? 'reject' : ($score >= $config->textReviewThreshold ? 'review' : 'approve'),
            'flags'    => $flags,
            'pii'      => $pii,
        ];
    }

    /**
     * Analiza varios campos juntos (título + descripción + etiquetas...).
     *
     * @param array<string, string> $fields
     *
     * @return array{score: int, decision: string, flags: list<array<string, mixed>>, pii: array<string, list<string>>}
     */
    public function analyzeFields(array $fields, array $options = []): array
    {
        return $this->analyze(implode("\n", array_filter($fields, static fn ($v) => is_string($v) && $v !== '')), $options);
    }

    /**
     * Reemplaza teléfonos, correos, RUT y enlaces por una marca neutra: los datos de contacto
     * no deben viajar en el texto público (se contacta por el chat de la plataforma).
     */
    public function maskPii(string $text, bool $maskUrls = false): string
    {
        $mark = '[dato oculto: usa el chat]';
        $text = preg_replace(self::EMAIL_REGEX, $mark, $text) ?? $text;
        $text = preg_replace_callback(self::RUT_REGEX, static fn (array $m): string => Rut::isValid($m[0]) ? '[RUT oculto]' : $m[0], $text) ?? $text;
        $text = preg_replace(self::PHONE_REGEX, $mark, $text) ?? $text;

        if ($maskUrls) {
            $text = preg_replace(self::URL_REGEX, '[enlace oculto]', $text) ?? $text;
        }

        return $text;
    }

    /**
     * @return array<string, list<string>>
     */
    public function detectPii(string $text): array
    {
        $out = ['phone' => [], 'email' => [], 'rut' => [], 'url' => []];

        if (preg_match_all(self::PHONE_REGEX, $text, $m)) {
            $out['phone'] = array_values(array_unique(array_map('trim', $m[0])));
        }
        if (preg_match_all(self::EMAIL_REGEX, $text, $m)) {
            $out['email'] = array_values(array_unique(array_map('trim', $m[0])));
        }
        if (preg_match_all(self::RUT_REGEX, $text, $m)) {
            $out['rut'] = array_values(array_filter(array_unique($m[0]), static fn (string $r): bool => Rut::isValid($r)));
        }
        if (preg_match_all(self::URL_REGEX, $text, $m)) {
            $out['url'] = array_values(array_unique($m[0]));
        }

        return $out;
    }

    // ------------------------------------------------------------------

    /**
     * @param list<string> $domains
     *
     * @return list<string>
     */
    private function suspiciousLinks(string $text, array $domains): array
    {
        $found = [];
        if (preg_match_all(self::URL_REGEX, $text, $m)) {
            foreach ($m[0] as $url) {
                $host = strtolower(parse_url(str_contains($url, '://') ? $url : 'http://' . $url, PHP_URL_HOST) ?: $url);
                $host = preg_replace('/^www\./', '', $host) ?? $host;
                foreach ($domains as $bad) {
                    if ($host === $bad || str_ends_with($host, '.' . $bad)) {
                        $found[] = $host;
                    }
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * @return list<array{code: string, label: string, weight: int, matches: list<string>}>
     */
    private function styleSignals(string $text): array
    {
        $signals = [];
        $letters = preg_replace('/[^\p{L}]/u', '', $text) ?? '';

        if (mb_strlen($letters) >= 30) {
            $upper = preg_match_all('/\p{Lu}/u', $letters);
            if ($upper / max(mb_strlen($letters), 1) > 0.65) {
                $signals[] = ['code' => 'all_caps', 'label' => 'Texto casi todo en mayúsculas', 'weight' => 8, 'matches' => []];
            }
        }

        if (preg_match('/(.)\1{7,}/u', $text) === 1 || preg_match('/[!?]{4,}/', $text) === 1) {
            $signals[] = ['code' => 'repetition', 'label' => 'Caracteres repetidos o exceso de signos', 'weight' => 8, 'matches' => []];
        }

        return $signals;
    }

    private function piiLabel(string $kind): string
    {
        return ['phone' => 'teléfono', 'email' => 'correo', 'rut' => 'RUT', 'url' => 'enlace'][$kind] ?? $kind;
    }

    private function config(): Moderation
    {
        return $this->config ?? config(Moderation::class);
    }
}
