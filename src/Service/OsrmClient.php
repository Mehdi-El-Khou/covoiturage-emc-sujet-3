<?php

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client OSRM (Open Source Routing Machine) — distance et tracé routiers.
 *
 * API publique par défaut : https://router.project-osrm.org
 * Respecter les conditions d'usage (usage raisonnable, cache, pas de scrape massif).
 */
final class OsrmClient
{
    private const TIMEOUT = 3.0;
    private const CACHE_TTL = 86400; // 24 h

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(default:osrm_url_default:OSRM_URL)%')]
        private readonly string $baseUrl = 'https://router.project-osrm.org',
    ) {
    }

    /**
     * Itinéraire voiture entre deux points GPS.
     *
     * @return array{distance_km: float, duration_s: float, geometry: list<array{0: float, 1: float}>}|null
     */
    public function driving(float $lat1, float $lng1, float $lat2, float $lng2): ?array
    {
        return $this->drivingWaypoints([
            [$lat1, $lng1],
            [$lat2, $lng2],
        ]);
    }

    /**
     * Itinéraire multi-étapes.
     *
     * @param list<array{0: float, 1: float}> $points [lat, lng]
     *
     * @return array{distance_km: float, duration_s: float, geometry: list<array{0: float, 1: float}>}|null
     */
    public function drivingWaypoints(array $points): ?array
    {
        if (\count($points) < 2) {
            return null;
        }

        $base = rtrim($this->baseUrl, '/');
        if ('' === $base) {
            return null;
        }

        $coords = [];
        foreach ($points as [$lat, $lng]) {
            $coords[] = sprintf('%.6f,%.6f', $lng, $lat);
        }
        $path = implode(';', $coords);
        $cacheKey = 'osrm_drv_'.hash('xxh128', $path);

        $item = $this->cache->getItem($cacheKey);
        if ($item->isHit()) {
            /** @var array{distance_km: float, duration_s: float, geometry: list<array{0: float, 1: float}>} $cached */
            $cached = $item->get();

            return $cached;
        }

        $url = sprintf('%s/route/v1/driving/%s?overview=full&geometries=geojson', $base, $path);

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT + 0.5,
                'headers' => [
                    'User-Agent' => 'CovoiturageEMC/1.0 (PFE Challenge; academic demo)',
                ],
            ]);
            $data = $response->toArray(false);
        } catch (\Throwable $e) {
            $this->logger->info('OSRM indisponible, repli estimation.', ['reason' => $e->getMessage()]);

            return null;
        }

        if (($data['code'] ?? '') !== 'Ok' || empty($data['routes'][0])) {
            $this->logger->info('OSRM sans itinéraire.', ['code' => $data['code'] ?? null]);

            return null;
        }

        $route = $data['routes'][0];
        $distanceM = (float) ($route['distance'] ?? 0);
        $durationS = (float) ($route['duration'] ?? 0);
        $coordinates = $route['geometry']['coordinates'] ?? [];

        $geometry = [];
        foreach ($coordinates as $pair) {
            if (!\is_array($pair) || \count($pair) < 2) {
                continue;
            }
            // GeoJSON = [lng, lat] → Leaflet = [lat, lng]
            $geometry[] = [(float) $pair[1], (float) $pair[0]];
        }

        $result = [
            'distance_km' => round($distanceM / 1000, 2),
            'duration_s' => $durationS,
            'geometry' => $geometry,
        ];

        $item->set($result)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($item);

        return $result;
    }
}
