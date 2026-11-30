<?php

namespace App\Service;

use App\Entity\City;

/**
 * Distance / tracé routier : OSRM en priorité, estimation GeoDistance en secours.
 */
final class RoadRouter
{
    public const SOURCE_OSRM = 'osrm';
    public const SOURCE_ESTIMATE = 'estimate';

    public function __construct(
        private readonly OsrmClient $osrm,
    ) {
    }

    /**
     * @return array{
     *     distance_km: float,
     *     source: self::SOURCE_*,
     *     geometry: list<array{0: float, 1: float}>,
     *     duration_s: float|null
     * }
     */
    public function betweenCities(City $from, City $to): array
    {
        return $this->between(
            $from->getLatitude(),
            $from->getLongitude(),
            $to->getLatitude(),
            $to->getLongitude(),
        );
    }

    /**
     * @return array{
     *     distance_km: float,
     *     source: self::SOURCE_*,
     *     geometry: list<array{0: float, 1: float}>,
     *     duration_s: float|null
     * }
     */
    public function between(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        $osrm = $this->osrm->driving($lat1, $lng1, $lat2, $lng2);
        if (null !== $osrm && $osrm['distance_km'] > 0) {
            return [
                'distance_km' => $osrm['distance_km'],
                'source' => self::SOURCE_OSRM,
                'geometry' => $osrm['geometry'],
                'duration_s' => $osrm['duration_s'],
            ];
        }

        $km = GeoDistance::roadKm($lat1, $lng1, $lat2, $lng2);

        return [
            'distance_km' => round($km, 2),
            'source' => self::SOURCE_ESTIMATE,
            'geometry' => [[$lat1, $lng1], [$lat2, $lng2]],
            'duration_s' => null,
        ];
    }

    /**
     * Tracé multi-étapes (carte trajet).
     *
     * @param list<City> $cities
     *
     * @return array{
     *     distance_km: float,
     *     source: self::SOURCE_*,
     *     geometry: list<array{0: float, 1: float}>,
     *     duration_s: float|null
     * }
     */
    public function alongCities(array $cities): array
    {
        $points = [];
        foreach ($cities as $city) {
            if (!$city instanceof City) {
                continue;
            }
            $points[] = [$city->getLatitude(), $city->getLongitude()];
        }

        if (\count($points) < 2) {
            return [
                'distance_km' => 0.0,
                'source' => self::SOURCE_ESTIMATE,
                'geometry' => $points,
                'duration_s' => null,
            ];
        }

        $osrm = $this->osrm->drivingWaypoints($points);
        if (null !== $osrm && $osrm['distance_km'] > 0) {
            return [
                'distance_km' => $osrm['distance_km'],
                'source' => self::SOURCE_OSRM,
                'geometry' => $osrm['geometry'],
                'duration_s' => $osrm['duration_s'],
            ];
        }

        $total = 0.0;
        $geometry = [];
        for ($i = 0; $i < \count($points); ++$i) {
            $geometry[] = $points[$i];
            if ($i > 0) {
                $total += GeoDistance::roadKm(
                    $points[$i - 1][0],
                    $points[$i - 1][1],
                    $points[$i][0],
                    $points[$i][1],
                );
            }
        }

        return [
            'distance_km' => round($total, 2),
            'source' => self::SOURCE_ESTIMATE,
            'geometry' => $geometry,
            'duration_s' => null,
        ];
    }
}
