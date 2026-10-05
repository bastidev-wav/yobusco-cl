<?php

declare(strict_types=1);

namespace App\Libraries;

use GdImage;

/**
 * Hash perceptual "dHash" de 64 bits (16 caracteres hex) para detectar imágenes casi
 * idénticas aunque hayan sido recomprimidas o redimensionadas.
 */
final class ImageHash
{
    public static function dhash(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));

        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= self::gray(imagecolorat($small, $x, $y)) > self::gray(imagecolorat($small, $x + 1, $y)) ? '1' : '0';
            }
        }
        imagedestroy($small);

        $hex = '';
        foreach (str_split($bits, 8) as $byte) {
            $hex .= str_pad(dechex(bindec($byte)), 2, '0', STR_PAD_LEFT);
        }

        return $hex;
    }

    /** Distancia de Hamming entre dos hashes hex de 16 caracteres (0 = idénticos). */
    public static function distance(string $a, string $b): int
    {
        if (strlen($a) !== 16 || strlen($b) !== 16 || ! ctype_xdigit($a) || ! ctype_xdigit($b)) {
            return 64;
        }

        $xor      = hex2bin($a) ^ hex2bin($b);
        $distance = 0;
        for ($i = 0, $len = strlen($xor); $i < $len; $i++) {
            $byte = ord($xor[$i]);
            while ($byte) {
                $distance += $byte & 1;
                $byte >>= 1;
            }
        }

        return $distance;
    }

    private static function gray(int $rgb): int
    {
        return (int) ((($rgb >> 16) & 0xFF) * 0.299 + (($rgb >> 8) & 0xFF) * 0.587 + ($rgb & 0xFF) * 0.114);
    }
}
