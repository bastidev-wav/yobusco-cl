<?php

declare(strict_types=1);

namespace App\Services\Moderation\Image;

use App\Enums\ModerationVerdict;
use Config\Moderation;
use GdImage;

/**
 * Proveedor LOCAL (sin servicios externos): heurísticas rápidas con GD.
 *
 * IMPORTANTE (alcance honesto): esto NO es un clasificador de contenido por aprendizaje
 * automático. Detecta señales burdas — proporción de píxeles de tono piel, imágenes en
 * blanco/ruido y proporciones anómalas — y por diseño NUNCA bloquea por sí solo: ante
 * la duda deriva a revisión humana. Para detección real de desnudez, violencia o contenido
 * manipulado conecte un proveedor externo vía ImageModerationInterface.
 */
class LocalImageModerationProvider implements ImageModerationInterface
{
    public function __construct(private readonly ?Moderation $config = null)
    {
    }

    public function name(): string
    {
        return 'local';
    }

    public function analyze(string $path, array $meta = []): ImageModerationResult
    {
        $config = $this->config ?? config(Moderation::class);
        $image  = $this->load($path);

        if ($image === null) {
            return new ImageModerationResult(ModerationVerdict::MANUAL_REVIEW, 60, [[
                'code' => 'unreadable', 'label' => 'No se pudo leer la imagen para analizarla',
            ]], $this->name());
        }

        $flags   = [];
        $verdict = ModerationVerdict::SAFE;
        $score   = 0.0;

        [$skin, $variance] = $this->sample($image);
        imagedestroy($image);

        if ($skin >= $config->skinRatioReview) {
            $verdict = ModerationVerdict::MANUAL_REVIEW;
            $score   = max($score, 65);
            $flags[] = ['code' => 'skin_ratio_high', 'label' => 'Gran proporción de tonos piel', 'detail' => sprintf('%.0f%% de la imagen', $skin * 100)];
        } elseif ($skin >= $config->skinRatioSuspicious) {
            $verdict = $verdict->worst(ModerationVerdict::SUSPICIOUS);
            $score   = max($score, 35);
            $flags[] = ['code' => 'skin_ratio_medium', 'label' => 'Proporción elevada de tonos piel', 'detail' => sprintf('%.0f%% de la imagen', $skin * 100)];
        }

        if ($variance < 12.0) {
            $verdict = $verdict->worst(ModerationVerdict::SUSPICIOUS);
            $score   = max($score, 30);
            $flags[] = ['code' => 'blank_image', 'label' => 'Imagen casi uniforme o en blanco'];
        }

        $width  = (int) ($meta['width'] ?? 0);
        $height = (int) ($meta['height'] ?? 0);
        if ($width > 0 && $height > 0 && max($width, $height) / min($width, $height) > 4.5) {
            $verdict = $verdict->worst(ModerationVerdict::SUSPICIOUS);
            $score   = max($score, 25);
            $flags[] = ['code' => 'extreme_aspect_ratio', 'label' => 'Proporciones inusuales (posible banner o captura)'];
        }

        return new ImageModerationResult($verdict, $score, $flags, $this->name());
    }

    private function load(string $path): ?GdImage
    {
        if (! is_file($path)) {
            return null;
        }

        $data = @file_get_contents($path);
        if ($data === false) {
            return null;
        }

        $image = @imagecreatefromstring($data);

        return $image instanceof GdImage ? $image : null;
    }

    /**
     * Muestrea la imagen reducida: proporción de píxeles "piel" y varianza de luminancia.
     *
     * @return array{0: float, 1: float}
     */
    private function sample(GdImage $image): array
    {
        $size   = 64;
        $small  = imagecreatetruecolor($size, $size);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $size, $size, imagesx($image), imagesy($image));

        $skin = 0;
        $sum  = 0.0;
        $sum2 = 0.0;
        $n    = $size * $size;

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $rgb = imagecolorat($small, $x, $y);
                $r   = ($rgb >> 16) & 0xFF;
                $g   = ($rgb >> 8) & 0xFF;
                $b   = $rgb & 0xFF;

                $luma = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $sum += $luma;
                $sum2 += $luma * $luma;

                $cb = 128 - 0.168736 * $r - 0.331264 * $g + 0.5 * $b;
                $cr = 128 + 0.5 * $r - 0.418688 * $g - 0.081312 * $b;

                if ($luma > 40 && $cb >= 77 && $cb <= 127 && $cr >= 133 && $cr <= 173 && $r > $g && $r > $b) {
                    $skin++;
                }
            }
        }
        imagedestroy($small);

        $mean     = $sum / $n;
        $variance = max($sum2 / $n - $mean * $mean, 0.0);

        return [$skin / $n, sqrt($variance)];
    }
}
