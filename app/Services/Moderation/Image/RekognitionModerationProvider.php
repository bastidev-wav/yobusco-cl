<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

use App\Enums\ModerationVerdict;
use App\Libraries\AwsSigV4;
use Config\Moderation;

/**
 * Moderación con AWS Rekognition (DetectModerationLabels). Credenciales en .env:
 * moderation.awsAccessKeyId, moderation.awsSecretAccessKey, moderation.awsRegion (y awsSessionToken si usas
 * credenciales temporales). Usa un usuario IAM con SOLO el permiso rekognition:DetectModerationLabels.
 *
 * Rekognition devuelve etiquetas de primer nivel con su confianza (0-100). Esta tabla las convierte en el
 * veredicto de YoBusco (umbral de confianza => veredicto, riesgo):
 *
 *   Explicit Nudity            ≥ 90 bloqueada · ≥ 60 revisión manual
 *   Violence                   ≥ 90 bloqueada · ≥ 70 revisión manual
 *   Visually Disturbing        ≥ 85 revisión manual
 *   Hate Symbols               ≥ 70 revisión manual
 *   Non-Explicit Nudity …      ≥ 80 revisión manual · ≥ 60 sospechosa
 *   Drugs & Tobacco            ≥ 85 revisión manual
 *   Gambling / Rude Gestures   ≥ 90 sospechosa
 *   Swimwear or Underwear / Alcohol: se ignoran (son productos legítimos en un marketplace)
 *
 * Ver docs/INTEGRACIONES.md.
 */
class RekognitionModerationProvider implements ImageModerationInterface
{
    use ExternalProviderSupport;

    /** etiqueta de primer nivel => [[confianza mínima, veredicto, riesgo]] de mayor a menor gravedad */
    private const RULES = [
        'Explicit Nudity'     => [[90, ModerationVerdict::BLOCKED, 95], [60, ModerationVerdict::MANUAL_REVIEW, 75]],
        'Violence'            => [[90, ModerationVerdict::BLOCKED, 90], [70, ModerationVerdict::MANUAL_REVIEW, 70]],
        'Visually Disturbing' => [[85, ModerationVerdict::MANUAL_REVIEW, 70]],
        'Hate Symbols'        => [[70, ModerationVerdict::MANUAL_REVIEW, 75]],
        'Non-Explicit Nudity of Intimate parts and Kissing' => [[80, ModerationVerdict::MANUAL_REVIEW, 65], [60, ModerationVerdict::SUSPICIOUS, 40]],
        'Drugs & Tobacco'     => [[85, ModerationVerdict::MANUAL_REVIEW, 60]],
        'Gambling'            => [[90, ModerationVerdict::SUSPICIOUS, 35]],
        'Rude Gestures'       => [[90, ModerationVerdict::SUSPICIOUS, 35]],
    ];

    public function __construct(private readonly ?Moderation $config = null)
    {
    }

    public function name(): string
    {
        return 'rekognition';
    }

    public function analyze(string $path, array $meta = []): ImageModerationResult
    {
        if (! $this->mayLeaveTheServer($meta)) {
            return $this->skipped();
        }

        $config = $this->config();
        if ($config->awsAccessKeyId === '' || $config->awsSecretAccessKey === '') {
            throw new \RuntimeException('Faltan moderation.awsAccessKeyId / awsSecretAccessKey en .env.');
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            throw new \RuntimeException('No se pudo leer la imagen.');
        }

        $host    = 'rekognition.' . $config->awsRegion . '.amazonaws.com';
        $body    = (string) json_encode(['Image' => ['Bytes' => base64_encode($bytes)], 'MinConfidence' => 50]);
        $signer  = new AwsSigV4($config->awsAccessKeyId, $config->awsSecretAccessKey, $config->awsRegion, 'rekognition', $config->awsSessionToken ?: null);
        $headers = $signer->sign('POST', $host, '/', [], ['content-type' => 'application/x-amz-json-1.1', 'x-amz-target' => 'RekognitionService.DetectModerationLabels'], $body);

        [$status, $data] = $this->postJson('https://' . $host . '/', $headers, $body);

        if ($status !== 200 || ! isset($data['ModerationLabels']) || ! is_array($data['ModerationLabels'])) {
            throw new \RuntimeException('Rekognition respondió con error (' . $status . '): ' . ($data['message'] ?? $data['Message'] ?? $data['__type'] ?? 'sin detalle'));
        }

        return $this->interpret($data['ModerationLabels']);
    }

    /** @param list<array<string, mixed>> $labels */
    private function interpret(array $labels): ImageModerationResult
    {
        $verdict = ModerationVerdict::SAFE;
        $score   = 0.0;
        $flags   = [];

        foreach ($labels as $label) {
            // Solo etiquetas de primer nivel: las de niveles inferiores traen su padre en ParentName y repetirían la bandera.
            if ((string) ($label['ParentName'] ?? '') !== '') {
                continue;
            }

            $name       = (string) ($label['Name'] ?? '');
            $confidence = (float) ($label['Confidence'] ?? 0);

            foreach (self::RULES[$name] ?? [] as [$minimum, $ruleVerdict, $risk]) {
                if ($confidence >= $minimum) {
                    $verdict = $verdict->worst($ruleVerdict);
                    $score   = max($score, (float) $risk);
                    $flags[] = ['code' => 'rekognition_' . strtolower((string) preg_replace('/[^a-z]+/i', '_', $name)), 'label' => $name, 'detail' => sprintf('%.0f%% de confianza', $confidence)];
                    break;
                }
            }
        }

        return new ImageModerationResult($verdict, $score, $flags, $this->name());
    }
}
