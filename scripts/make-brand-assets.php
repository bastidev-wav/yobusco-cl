<?php

declare(strict_types=1);

/**
 * Genera los recursos de marca (PNG con transparencia) a partir del logo original.
 *
 *   php scripts/make-brand-assets.php
 *
 * Entrada:  resources/brand/logo-original.webp   (logo sobre fondo claro, 2 colores: naranjo y gris oscuro)
 * Salida:   public/assets/img/brand/*.png
 *
 * Cómo funciona: cada píxel del original es una mezcla de fondo claro y UNA de las dos tintas (naranjo o
 * gris oscuro). Se estima la tinta y su proporción (alfa) píxel a píxel, lo que conserva el suavizado de
 * los bordes y permite recolorear la tinta oscura para el modo oscuro sin halos blancos.
 */

$root   = dirname(__DIR__);
$source = $root . '/resources/brand/logo-original.webp';
$outDir = $root . '/public/assets/img/brand';

if (! function_exists('imagecreatefromwebp')) {
    fwrite(STDERR, "GD sin soporte WebP.\n");
    exit(1);
}

$src = imagecreatefromwebp($source);
$w   = imagesx($src);
$h   = imagesy($src);

$bg     = [254, 254, 254];
$orange = [254, 110, 2];
$dark   = [39, 47, 51];
$light  = [245, 245, 244]; // tinta oscura recoloreada para el modo oscuro

if (! is_dir($outDir) && ! mkdir($outDir, 0775, true)) {
    fwrite(STDERR, "No se pudo crear {$outDir}\n");
    exit(1);
}

/**
 * Separa fondo y tintas. Devuelve para cada píxel [índice de tinta (0 naranjo, 1 oscuro), alfa 0..255].
 *
 * @return array{0: list<list<int>>, 1: list<list<int>>}
 */
function separate(GdImage $img, array $bg, array $inks, int $w, int $h): array
{
    $ink   = [];
    $alpha = [];

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($img, $x, $y);
            $p = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];

            $best = [1.0e9, 0, 0.0];
            foreach ($inks as $i => $fg) {
                $d  = [$fg[0] - $bg[0], $fg[1] - $bg[1], $fg[2] - $bg[2]];
                $v  = [$p[0] - $bg[0], $p[1] - $bg[1], $p[2] - $bg[2]];
                $t  = ($v[0] * $d[0] + $v[1] * $d[1] + $v[2] * $d[2]) / ($d[0] ** 2 + $d[1] ** 2 + $d[2] ** 2);
                $t  = max(0.0, min(1.0, $t));
                $r  = ($v[0] - $t * $d[0]) ** 2 + ($v[1] - $t * $d[1]) ** 2 + ($v[2] - $t * $d[2]) ** 2;
                if ($r < $best[0]) {
                    $best = [$r, $i, $t];
                }
            }

            // El ruido de compresión alrededor de los bordes no debe dejar "polvo" semitransparente.
            $a = $best[2] < 0.05 ? 0.0 : ($best[2] > 0.97 ? 1.0 : $best[2]);
            $ink[$y][$x]   = $best[1];
            $alpha[$y][$x] = (int) round($a * 255);
        }
    }

    return [$ink, $alpha];
}

/** Construye un PNG RGBA con las tintas indicadas (índice => color). */
function render(array $ink, array $alpha, array $colors, int $w, int $h, ?callable $mask = null): GdImage
{
    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $a = $alpha[$y][$x];
            if ($a === 0 || ($mask !== null && $mask($x, $y))) {
                continue;
            }
            $c = $colors[$ink[$y][$x]];
            imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $c[0], $c[1], $c[2], 127 - (int) round($a / 255 * 127)));
        }
    }

    return $out;
}

/** Recorta al contenido visible (con margen) y opcionalmente cambia el ancho. */
function crop(GdImage $img, int $pad = 0, ?int $targetWidth = null, ?array $box = null): GdImage
{
    $w = imagesx($img);
    $h = imagesy($img);

    if ($box === null) {
        [$x0, $y0, $x1, $y1] = [$w, $h, 0, 0];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (((imagecolorat($img, $x, $y) >> 24) & 127) < 100) {
                    $x0 = min($x0, $x);
                    $y0 = min($y0, $y);
                    $x1 = max($x1, $x);
                    $y1 = max($y1, $y);
                }
            }
        }
    } else {
        [$x0, $y0, $x1, $y1] = $box;
    }

    $cw  = $x1 - $x0 + 1 + $pad * 2;
    $ch  = $y1 - $y0 + 1 + $pad * 2;
    $tw  = $targetWidth ?? $cw;
    $th  = (int) round($ch * $tw / $cw);
    $out = imagecreatetruecolor($tw, $th);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $img, 0, 0, $x0 - $pad, $y0 - $pad, $tw, $th, $cw, $ch);

    return $out;
}

/** Lienzo cuadrado transparente (o con fondo) con la imagen centrada. */
function square(GdImage $img, int $size, float $fill = 0.78, ?array $background = null): GdImage
{
    $w = imagesx($img);
    $h = imagesy($img);

    $out = imagecreatetruecolor($size, $size);
    if ($background === null) {
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    } else {
        imagefill($out, 0, 0, imagecolorallocate($out, $background[0], $background[1], $background[2]));
    }

    $scale = $size * $fill / max($w, $h);
    $dw    = (int) round($w * $scale);
    $dh    = (int) round($h * $scale);
    imagealphablending($out, true);
    imagecopyresampled($out, $img, (int) (($size - $dw) / 2), (int) (($size - $dh) / 2), 0, 0, $dw, $dh, $w, $h);
    imagesavealpha($out, true);

    return $out;
}

function save(GdImage $img, string $path): void
{
    imagesavealpha($img, true);
    imagepng($img, $path, 9);
    printf("  %-34s %5dx%-4d %6.1f KB\n", basename($path), imagesx($img), imagesy($img), filesize($path) / 1024);
}

// ---------------------------------------------------------------------------------------------

[$ink, $alpha] = separate($src, $bg, [$orange, $dark], $w, $h);

// Logo completo (con lema) en claro y oscuro.
$fullLight = render($ink, $alpha, [$orange, $dark], $w, $h);
$fullDark  = render($ink, $alpha, [$orange, $light], $w, $h);

// "Principal": sin el lema (se enmascara el área del lema; la lupa del logo termina antes de x=700).
$noTagline = static fn (int $x, int $y): bool => $x >= 700 && $y >= 420;
$mainLight = render($ink, $alpha, [$orange, $dark], $w, $h, $noTagline);
$mainDark  = render($ink, $alpha, [$orange, $light], $w, $h, $noTagline);

echo "Generando recursos en public/assets/img/brand\n";
save(crop($fullLight, 12, 1400), $outDir . '/logo.png');
save(crop($fullDark, 12, 1400), $outDir . '/logo-dark.png');
save(crop($mainLight, 10, 1000), $outDir . '/logo-main.png');
save(crop($mainDark, 10, 1000), $outDir . '/logo-main-dark.png');

// Isotipo: la lupa de la "Q" (aro + mango). Se aísla con una máscara geométrica sobre la tinta naranja
// (el aro mide ~125 px de radio y está centrado en (470, 310); el mango es una cápsula diagonal).
$outsideMark = static function (int $x, int $y) use ($ink): bool {
    if ($ink[$y][$x] !== 0) {
        return true; // la tinta oscura (la "B") nunca es parte de la lupa
    }
    $inRing = (($x - 470) ** 2 + ($y - 310) ** 2) <= 128 ** 2;

    // Distancia al segmento del mango (548,388) -> (630,470).
    [$ax, $ay, $bx, $by] = [548, 388, 630, 470];
    $t  = max(0.0, min(1.0, (($x - $ax) * ($bx - $ax) + ($y - $ay) * ($by - $ay)) / (($bx - $ax) ** 2 + ($by - $ay) ** 2)));
    $dx = $x - ($ax + $t * ($bx - $ax));
    $dy = $y - ($ay + $t * ($by - $ay));
    $inHandle = ($dx ** 2 + $dy ** 2) <= 36 ** 2;

    return ! ($inRing || $inHandle);
};
$mark = crop(render($ink, $alpha, [$orange, $dark], $w, $h, $outsideMark), 6);
save(square($mark, 512), $outDir . '/mark.png');
save(square($mark, 192), $outDir . '/icon-192.png');
save(square($mark, 32, 0.92), $outDir . '/favicon-32.png');
save(square($mark, 16, 0.94), $outDir . '/favicon-16.png');
save(square($mark, 180, 0.7, [255, 255, 255]), $outDir . '/apple-touch-icon.png');

// Imagen para compartir en redes (Open Graph 1200x630) sobre fondo claro.
$og = imagecreatetruecolor(1200, 630);
imagefill($og, 0, 0, imagecolorallocate($og, 250, 250, 250));
$logo = crop($fullLight, 0, 900);
imagealphablending($og, true);
imagecopy($og, $logo, (int) ((1200 - imagesx($logo)) / 2), (int) ((630 - imagesy($logo)) / 2), 0, 0, imagesx($logo), imagesy($logo));
save($og, $outDir . '/og-default.png');


// favicon.ico (contenedor ICO con PNG incrustados de 16 y 32 px; lo aceptan todos los navegadores actuales).
$ico = [];
foreach ([16, 32] as $size) {
    $ico[$size] = (string) file_get_contents($outDir . "/favicon-{$size}.png");
}
$header  = pack('vvv', 0, 1, count($ico));
$entries = '';
$data    = '';
$offset  = 6 + 16 * count($ico);
foreach ($ico as $size => $png) {
    $entries .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($png), $offset + strlen($data));
    $data    .= $png;
}
file_put_contents($root . '/public/favicon.ico', $header . $entries . $data);
printf("  %-34s %5s %6.1f KB\n", 'public/favicon.ico', '16+32', filesize($root . '/public/favicon.ico') / 1024);
echo "Listo.\n";
