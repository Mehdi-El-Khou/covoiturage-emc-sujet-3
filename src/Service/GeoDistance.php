<?php

namespace App\Service;

/**
 * Distances entre deux points GPS.
 *
 * Le facteur « route » sert de secours quand OSRM est indisponible
 * (voir RoadRouter / OsrmClient). Identique à ml/features.py.
 */
final class GeoDistance
{
    public const EARTH_RADIUS_KM = 6371.0088;
    public const ROAD_FACTOR = 1.25;

    /** Distance à vol d'oiseau, en kilomètres. */
    public static function straightKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /** Distance routière estimée, en kilomètres. */
    public static function roadKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        return self::straightKm($lat1, $lng1, $lat2, $lng2) * self::ROAD_FACTOR;
    }
}
