<?php

declare(strict_types=1);

namespace App\Libraries;

use GdImage;

/**
 * Lee la orientación EXIF (1-8) de un JPEG sin depender de la extensión `exif`, y la aplica
 * a un GdImage. Evita que las fotos tomadas con el teléfono aparezcan rotadas. Como la
 * imagen se vuelve a codificar, el resto de los metadatos (GPS, cámara, etc.) se descarta.
 */
final class ExifOrientation
{
    public static function read(string $bytes): int
    {
        if (strlen($bytes) < 12 || $bytes[0] !== "\xFF" || $bytes[1] !== "\xD8") {
            return 1;
        }

        $offset = 2;
        $length = strlen($bytes);

        while ($offset + 4 < $length) {
            if ($bytes[$offset] !== "\xFF") {
                break;
            }

            $marker  = ord($bytes[$offset + 1]);
            $segSize = unpack('n', substr($bytes, $offset + 2, 2))[1] ?? 0;

            if ($marker === 0xE1 && substr($bytes, $offset + 4, 6) === "Exif\0\0") {
                return self::parseTiff(substr($bytes, $offset + 10, $segSize - 8));
            }

            if ($marker === 0xDA || $segSize < 2) {
                break;
            }

            $offset += 2 + $segSize;
        }

        return 1;
    }

    public static function apply(GdImage $image, int $orientation): GdImage
    {
        $result = match ($orientation) {
            2       => self::flip($image, IMG_FLIP_HORIZONTAL),
            3       => imagerotate($image, 180, 0),
            4       => self::flip($image, IMG_FLIP_VERTICAL),
            5       => self::flip(imagerotate($image, -90, 0) ?: $image, IMG_FLIP_HORIZONTAL),
            6       => imagerotate($image, -90, 0),
            7       => self::flip(imagerotate($image, 90, 0) ?: $image, IMG_FLIP_HORIZONTAL),
            8       => imagerotate($image, 90, 0),
            default => $image,
        };

        return $result instanceof GdImage ? $result : $image;
    }

    private static function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    private static function parseTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }

        $little = substr($tiff, 0, 2) === 'II';
        $short  = $little ? 'v' : 'n';
        $long   = $little ? 'V' : 'N';

        $ifdOffset = unpack($long, substr($tiff, 4, 4))[1] ?? 0;
        if ($ifdOffset < 8 || $ifdOffset + 2 > strlen($tiff)) {
            return 1;
        }

        $entries = unpack($short, substr($tiff, $ifdOffset, 2))[1] ?? 0;
        for ($i = 0; $i < min($entries, 64); $i++) {
            $pos = $ifdOffset + 2 + $i * 12;
            if ($pos + 12 > strlen($tiff)) {
                break;
            }

            $tag = unpack($short, substr($tiff, $pos, 2))[1] ?? 0;
            if ($tag === 0x0112) {
                $value = unpack($short, substr($tiff, $pos + 8, 2))[1] ?? 1;

                return ($value >= 1 && $value <= 8) ? $value : 1;
            }
        }

        return 1;
    }
}
