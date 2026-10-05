<?php

declare(strict_types=1);

namespace App\Database\Seeds\Support;

/**
 * Genera imágenes de ejemplo con GD (sin descargar nada ni usar fotos de terceros).
 *
 * Son ilustraciones abstractas con paletas frías y la etiqueta "DEMO", pensadas para el entorno de
 * desarrollo. Cada imagen usa una semilla distinta para que su hash perceptual sea único.
 */
final class DemoArt
{
    /** @var list<array{0: array{int,int,int}, 1: array{int,int,int}}> */
    private const PALETTES = [
        [[15, 118, 110], [45, 212, 191]], [[29, 78, 216], [96, 165, 250]], [[109, 40, 217], [167, 139, 250]],
        [[14, 116, 144], [103, 232, 249]], [[21, 128, 61], [134, 239, 172]], [[51, 65, 85], [148, 163, 184]],
        [[67, 56, 202], [165, 180, 252]], [[2, 132, 199], [186, 230, 253]], [[157, 23, 77], [244, 114, 182]],
    ];

    /**
     * @return string ruta absoluta de un JPEG temporal
     */
    public static function make(string $label, int $seed, string $caption = '', int $width = 1200, int $height = 900): string
    {
        mt_srand($seed);
        $img = imagecreatetruecolor($width, $height);
        [$a, $b] = self::PALETTES[$seed % count(self::PALETTES)];
        // Se oscurece el extremo claro para que el texto blanco siempre tenga contraste.
        $b = [(int) ($a[0] + ($b[0] - $a[0]) * 0.55), (int) ($a[1] + ($b[1] - $a[1]) * 0.55), (int) ($a[2] + ($b[2] - $a[2]) * 0.55)];

        // Degradado en diagonal.
        for ($y = 0; $y < $height; $y++) {
            $t = $y / max($height - 1, 1);
            $c = imagecolorallocate($img, (int) ($a[0] + ($b[0] - $a[0]) * $t), (int) ($a[1] + ($b[1] - $a[1]) * $t), (int) ($a[2] + ($b[2] - $a[2]) * $t));
            imageline($img, 0, $y, $width, $y, $c);
        }

        // Formas translúcidas con posiciones aleatorias reproducibles.
        imagealphablending($img, true);
        $shapes = mt_rand(7, 12);
        for ($i = 0; $i < $shapes; $i++) {
            $alpha = mt_rand(70, 115);
            $light = mt_rand(0, 1) === 1;
            $col   = imagecolorallocatealpha($img, $light ? 255 : 10, $light ? 255 : 20, $light ? 255 : 40, $alpha);
            $cx    = mt_rand(-100, $width + 100);
            $cy    = mt_rand(-100, $height + 100);
            $size  = mt_rand(120, 520);

            match (mt_rand(0, 2)) {
                0 => imagefilledellipse($img, $cx, $cy, $size, $size, $col),
                1 => imagefilledrectangle($img, $cx, $cy, $cx + $size, $cy + (int) ($size * 0.6), $col),
                default => imagefilledpolygon($img, [$cx, $cy, $cx + $size, $cy + mt_rand(0, 80), $cx + (int) ($size / 2), $cy + $size], $col),
            };
        }

        // Etiqueta grande (fuente de GD escalada x4) y marca DEMO.
        self::text($img, mb_strimwidth(self::ascii($label), 0, 28, '...'), (int) ($width / 2), (int) ($height * 0.46), 5, true);
        if ($caption !== '') {
            self::text($img, mb_strimwidth(self::ascii($caption), 0, 40, '...'), (int) ($width / 2), (int) ($height * 0.58), 3, false);
        }
        self::text($img, 'DEMO', $width - 90, $height - 40, 3, false);

        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'yb_demo_' . $seed . '_' . bin2hex(random_bytes(3)) . '.jpg';
        imagejpeg($img, $path, 88);
        imagedestroy($img);
        mt_srand();

        return $path;
    }

    /** GD no soporta UTF-8 en fuentes bitmap: se transliteran los acentos. */
    private static function ascii(string $text): string
    {
        return strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', '¿' => '', '¡' => '']);
    }

    private static function text(\GdImage $img, string $text, int $cx, int $cy, int $font, bool $big): void
    {
        $scale = $big ? 4 : 2;
        $w     = imagefontwidth($font) * strlen($text);
        $h     = imagefontheight($font);
        $tmp   = imagecreatetruecolor(max($w, 1), $h);
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        imagefill($tmp, 0, 0, imagecolorallocatealpha($tmp, 0, 0, 0, 127));
        imagestring($tmp, $font, 0, 0, $text, imagecolorallocate($tmp, 255, 255, 255));

        $dw = $w * $scale;
        $dh = $h * $scale;
        imagealphablending($img, true);
        imagecopyresized($img, $tmp, $cx - (int) ($dw / 2), $cy - (int) ($dh / 2), 0, 0, $dw, $dh, $w, $h);
        imagedestroy($tmp);
    }
}
