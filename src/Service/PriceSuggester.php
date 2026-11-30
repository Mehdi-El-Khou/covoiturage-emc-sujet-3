<?php

namespace App\Service;

use App\Entity\City;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Propose un prix par place pour un tronçon.
 *
 * 1. Distance routière via OSRM (sinon estimation GeoDistance).
 * 2. Le modèle d'IA (service Python) est interrogé avec road_km.
 * 3. S'il est éteint ou incohérent, calcul au kilomètre.
 */
class PriceSuggester
{
    /** Tarif moyen au kilomètre : identique au repère « sans IA » de ml/features.py. */
    public const MAD_PER_KM = 0.33;

    private const TIMEOUT_SECONDS = 1.5;
    private const MAX_PRICE = 2000;
    private const PAUSE_AFTER_FAILURE_SECONDS = 30;
    private const PAUSE_KEY = 'ml_price_service_down';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly CacheItemPoolInterface $cache,
        private readonly RoadRouter $roadRouter,
        #[Autowire('%env(ML_SERVICE_URL)%')]
        private readonly string $serviceUrl = '',
    ) {
    }

    public function suggest(City $from, City $to, \DateTimeImmutable $departure, int $seats): PriceSuggestion
    {
        $seats = max(1, min(8, $seats));
        $route = $this->roadRouter->betweenCities($from, $to);
        $distance = $route['distance_km'];

        return $this->fromModel($from, $to, $departure, $seats, $distance, $route['source'])
            ?? $this->estimate($distance, $route['source']);
    }

    /** Calcul « sans IA » : kilomètres x tarif moyen, arrondi à 5 MAD, fourchette de ±10 %. */
    public function estimate(float $distanceKm, string $distanceSource = RoadRouter::SOURCE_ESTIMATE): PriceSuggestion
    {
        $price = $this->roundToFive($distanceKm * self::MAD_PER_KM);
        $low = min($price, $this->roundToFive($price * 0.9));
        $high = max($price, $this->roundToFive($price * 1.1));

        return new PriceSuggestion($price, $low, $high, $distanceKm, PriceSuggestion::SOURCE_ESTIMATE, $distanceSource);
    }

    private function fromModel(
        City $from,
        City $to,
        \DateTimeImmutable $departure,
        int $seats,
        float $distance,
        string $distanceSource,
    ): ?PriceSuggestion {
        if ('' === trim($this->serviceUrl) || $this->cache->getItem(self::PAUSE_KEY)->isHit()) {
            return null;
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->serviceUrl, '/').'/suggest', [
                'json' => [
                    'from' => ['name' => $from->getName(), 'lat' => $from->getLatitude(), 'lng' => $from->getLongitude()],
                    'to' => ['name' => $to->getName(), 'lat' => $to->getLatitude(), 'lng' => $to->getLongitude()],
                    'depart_at' => $departure->format('Y-m-d\TH:i'),
                    'seats' => $seats,
                    'road_km' => $distance,
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS + 0.5,
            ]);
            $data = $response->toArray();
        } catch (\Throwable $e) {
            $this->logger->info('Service de prix indisponible, estimation au kilomètre utilisée.', ['reason' => $e->getMessage()]);
            $this->pause();

            return null;
        }

        $price = $data['price'] ?? null;
        $low = $data['low'] ?? null;
        $high = $data['high'] ?? null;
        if (!is_numeric($price) || !is_numeric($low) || !is_numeric($high)) {
            $this->logger->warning('Réponse inattendue du service de prix.');

            return null;
        }

        $price = (int) round((float) $price);
        $low = (int) round((float) $low);
        $high = (int) round((float) $high);
        if ($price < 1 || $price > self::MAX_PRICE || $low > $price || $high < $price) {
            $this->logger->warning('Prix incohérent renvoyé par le service de prix.', ['price' => $price, 'low' => $low, 'high' => $high]);

            return null;
        }

        return new PriceSuggestion($price, max(1, $low), $high, $distance, PriceSuggestion::SOURCE_MODEL, $distanceSource);
    }

    private function pause(): void
    {
        $item = $this->cache->getItem(self::PAUSE_KEY);
        $item->set(true)->expiresAfter(self::PAUSE_AFTER_FAILURE_SECONDS);
        $this->cache->save($item);
    }

    private function roundToFive(float $value): int
    {
        return max(5, (int) (round($value / 5) * 5));
    }
}
