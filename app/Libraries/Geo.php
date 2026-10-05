<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Cálculos geográficos y privacidad de ubicación.
 */
final class Geo
{
    private const EARTH_RADIUS_KM = 6371.0088;

    /** Distancia en km entre dos coordenadas (fórmula de Haversine). */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a    = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Fragmento SQL de distancia en km (Haversine). Los valores se castean a float
     * antes de interpolarlos, por lo que es seguro frente a inyección.
     */
    public static function distanceSql(string $latColumn, string $lngColumn, float $lat, float $lng): string
    {
        $lat = number_format($lat, 7, '.', '');
        $lng = number_format($lng, 7, '.', '');

        return sprintf(
            '(%1$.4f * 2 * ASIN(SQRT(POW(SIN(RADIANS(%2$s - %3$s) / 2), 2) + COS(RADIANS(%3$s)) * COS(RADIANS(%2$s)) * POW(SIN(RADIANS(%4$s - %5$s) / 2), 2))))',
            self::EARTH_RADIUS_KM,
            $latColumn,
            $lat,
            $lngColumn,
            $lng,
        );
    }

    /**
     * Caja delimitadora aproximada para prefiltrar por índice antes de calcular distancia.
     *
     * @return array{minLat: float, maxLat: float, minLng: float, maxLng: float}
     */
    public static function boundingBox(float $lat, float $lng, float $radiusKm): array
    {
        $latDelta = rad2deg($radiusKm / self::EARTH_RADIUS_KM);
        $lngDelta = rad2deg($radiusKm / (self::EARTH_RADIUS_KM * max(cos(deg2rad($lat)), 0.01)));

        return [
            'minLat' => $lat - $latDelta,
            'maxLat' => $lat + $latDelta,
            'minLng' => $lng - $lngDelta,
            'maxLng' => $lng + $lngDelta,
        ];
    }

    /**
     * Ubicación aproximada para privacidad: desplaza el punto exacto una distancia
     * pseudoaleatoria pero DETERMINISTA (misma entrada => mismo resultado), de modo que
     * recargar la página o promediar lecturas no permite recuperar el punto exacto.
     *
     * @return array{0: float, 1: float} [lat, lng]
     */
    public static function approximate(float $lat, float $lng, string $seed, int $radiusMeters = 450): array
    {
        $hash     = hash_hmac('sha256', $seed, (string) config('Encryption')->key, true);
        $angle    = (hexdec(bin2hex(substr($hash, 0, 4))) / 0xFFFFFFFF) * 2 * M_PI;
        $fraction = 0.35 + 0.65 * (hexdec(bin2hex(substr($hash, 4, 4))) / 0xFFFFFFFF);
        $meters   = $radiusMeters * $fraction;

        $dLat = ($meters * cos($angle)) / 111_320.0;
        $dLng = ($meters * sin($angle)) / (111_320.0 * max(cos(deg2rad($lat)), 0.01));

        return [round($lat + $dLat, 7), round($lng + $dLng, 7)];
    }

    /** Chile continental e insular: valida que las coordenadas sean plausibles. */
    public static function isInChile(float $lat, float $lng): bool
    {
        return $lat >= -56.5 && $lat <= -17.0 && $lng >= -110.0 && $lng <= -66.0;
    }
}
