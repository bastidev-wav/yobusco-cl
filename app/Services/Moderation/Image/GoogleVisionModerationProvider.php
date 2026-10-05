<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

use App\Enums\ModerationVerdict;
use Config\Moderation;

/**
 * Moderación con Google Cloud Vision (SafeSearch). Clave: moderation.googleVisionApiKey en .env.
 *
 * SafeSearch devuelve la probabilidad (UNKNOWN … VERY_UNLIKELY … VERY_LIKELY) de contenido adulto, violento,
 * "picante" (racy), médico y engañoso (spoof). Esta tabla las convierte en el veredicto de YoBusco:
 *
 *   adult / violence : VERY_LIKELY → bloqueada · LIKELY → revisión manual · POSSIBLE → sospechosa
 *   racy             : VERY_LIKELY → revisión manual · LIKELY → sospechosa
 *   medical          : VERY_LIKELY → revisión manual
 *   spoof            : se ignora (no es una infracción en un marketplace)
 *
 * Ver docs/INTEGRACIONES.md.
 */
class GoogleVisionModerationProvider implements ImageModerationInterface
{
    use ExternalProviderSupport;

    private const ENDPOINT = 'https://vision.googleapis.com/v1/images:annotate';

    private const RANK = ['UNKNOWN' => 0, 'VERY_UNLIKELY' => 1, 'UNLIKELY' => 2, 'POSSIBLE' => 3, 'LIKELY' => 4, 'VERY_LIKELY' => 5];

    /** categoría => [[probabilidad mínima, veredicto, riesgo]] de mayor a menor gravedad */
    private const RULES = [
        'adult'    => [['VERY_LIKELY', ModerationVerdict::BLOCKED, 95], ['LIKELY', ModerationVerdict::MANUAL_REVIEW, 75], ['POSSIBLE', ModerationVerdict::SUSPICIOUS, 40]],
        'violence' => [['VERY_LIKELY', ModerationVerdict::BLOCKED, 90], ['LIKELY', ModerationVerdict::MANUAL_REVIEW, 70], ['POSSIBLE', ModerationVerdict::SUSPICIOUS, 40]],
        'racy'     => [['VERY_LIKELY', ModerationVerdict::MANUAL_REVIEW, 70], ['LIKELY', ModerationVerdict::SUSPICIOUS, 45]],
        'medical'  => [['VERY_LIKELY', ModerationVerdict::MANUAL_REVIEW, 60]],
    ];

    private const LABELS = ['adult' => 'Contenido para adultos', 'violence' => 'Violencia', 'racy' => 'Contenido sugerente', 'medical' => 'Contenido médico explícito'];

    public function __construct(private readonly ?Moderation $config = null)
    {
    }

    public function name(): string
    {
        return 'google_vision';
    }

    public function analyze(string $path, array $meta = []): ImageModerationResult
    {
        if (! $this->mayLeaveTheServer($meta)) {
            return $this->skipped();
        }

        $key = $this->config()->googleVisionApiKey;
        if ($key === '') {
            throw new \RuntimeException('Falta moderation.googleVisionApiKey en .env.');
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new \RuntimeException('No se pudo leer la imagen.');
        }

        [$status, $data] = $this->postJson(
            self::ENDPOINT,
            ['Content-Type' => 'application/json', 'X-Goog-Api-Key' => $key],
            (string) json_encode(['requests' => [['image' => ['content' => base64_encode($bytes)], 'features' => [['type' => 'SAFE_SEARCH_DETECTION']]]]]),
        );

        $response = $data['responses'][0] ?? null;
        if ($status !== 200 || ! is_array($response) || isset($response['error'])) {
            throw new \RuntimeException('Google Vision respondió con error (' . $status . '): ' . ($response['error']['message'] ?? $data['error']['message'] ?? 'sin detalle'));
        }

        return $this->interpret((array) ($response['safeSearchAnnotation'] ?? []));
    }

    /** @param array<string, string> $annotation categoría => probabilidad */
    private function interpret(array $annotation): ImageModerationResult
    {
        if ($annotation === []) {
            throw new \RuntimeException('Google Vision no devolvió SafeSearch.');
        }

        $verdict = ModerationVerdict::SAFE;
        $score   = 0.0;
        $flags   = [];

        foreach (self::RULES as $category => $rules) {
            $likelihood = (string) ($annotation[$category] ?? 'UNKNOWN');
            foreach ($rules as [$minimum, $ruleVerdict, $risk]) {
                if ((self::RANK[$likelihood] ?? 0) >= self::RANK[$minimum]) {
                    $verdict = $verdict->worst($ruleVerdict);
                    $score   = max($score, (float) $risk);
                    $flags[] = ['code' => 'vision_' . $category, 'label' => self::LABELS[$category], 'detail' => $likelihood];
                    break;
                }
            }
        }

        return new ImageModerationResult($verdict, $score, $flags, $this->name());
    }
}
