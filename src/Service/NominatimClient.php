<?php

namespace App\Service;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client Nominatim (OpenStreetMap) — géocodage de lieux.
 *
 * Conditions d'usage : User-Agent identifiable, 1 requête/s max, cache obligatoire.
 * @see https://operations.osmfoundation.org/policies/nominatim/
 */
final class NominatimClient
{
    private const TIMEOUT = 4.0;
    private const CACHE_TTL = 604800; // 7 jours
    private const MIN_INTERVAL_US = 1_100_000;

    private static float $lastRequestAt = 0.0;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $cache,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(default:nominatim_url_default:NOMINATIM_URL)%')]
        private readonly string $baseUrl = 'https://nominatim.openstreetmap.org',
    ) {
    }

    /**
     * @return array{lat: float, lng: float, display_name: string}|null
     */
    public function geocode(string $query, string $countryCodes = 'ma'): ?array
    {
        $query = trim($query);
        if ('' === $query) {
            return null;
        }

        $base = rtrim($this->baseUrl, '/');
        if ('' === $base) {
            return null;
        }

        $cacheKey = 'nominatim_'.hash('xxh128', mb_strtolower($query).'|'.$countryCodes);
        $item = $this->cache->getItem($cacheKey);
        if ($item->isHit()) {
            /** @var array{lat: float, lng: float, display_name: string}|null $cached */
            $cached = $item->get();

            return $cached;
        }

        $this->throttle();

        try {
            $response = $this->httpClient->request('GET', $base.'/search', [
                'query' => [
                    'q' => $query,
                    'format' => 'json',
                    'limit' => 1,
                    'countrycodes' => $countryCodes,
                    'addressdetails' => 0,
                ],
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT + 0.5,
                'headers' => [
                    'User-Agent' => 'CovoiturageEMC/1.0 (PFE Challenge; academic; contact=pfe@educationmedia.ma)',
                    'Accept-Language' => 'fr',
                ],
            ]);
            $rows = $response->toArray(false);
        } catch (\Throwable $e) {
            $this->logger->info('Nominatim indisponible.', ['reason' => $e->getMessage()]);

            return null;
        }

        if (!\is_array($rows) || [] === $rows) {
            $item->set(null)->expiresAfter(3600);
            $this->cache->save($item);

            return null;
        }

        $row = $rows[0];
        $result = [
            'lat' => (float) ($row['lat'] ?? 0),
            'lng' => (float) ($row['lon'] ?? 0),
            'display_name' => (string) ($row['display_name'] ?? $query),
        ];

        if (0.0 === $result['lat'] && 0.0 === $result['lng']) {
            return null;
        }

        $item->set($result)->expiresAfter(self::CACHE_TTL);
        $this->cache->save($item);

        return $result;
    }

    private function throttle(): void
    {
        $now = microtime(true);
        $elapsed = ($now - self::$lastRequestAt) * 1_000_000;
        if ($elapsed < self::MIN_INTERVAL_US) {
            usleep((int) (self::MIN_INTERVAL_US - $elapsed));
        }
        self::$lastRequestAt = microtime(true);
    }
}
