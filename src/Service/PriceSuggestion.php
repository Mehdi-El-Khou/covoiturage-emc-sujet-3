<?php

namespace App\Service;

/**
 * Prix conseillé par place pour un tronçon, avec une fourchette.
 */
final readonly class PriceSuggestion
{
    public const SOURCE_MODEL = 'model';
    public const SOURCE_ESTIMATE = 'estimate';

    /**
     * @param self::SOURCE_* $source « model » : modèle d'IA ; « estimate » : calcul au kilomètre (secours)
     * @param string         $distanceSource « osrm » | « estimate »
     */
    public function __construct(
        public int $price,
        public int $low,
        public int $high,
        public float $distanceKm,
        public string $source,
        public string $distanceSource = RoadRouter::SOURCE_ESTIMATE,
    ) {
    }

    /**
     * @return array{price: int, low: int, high: int, distanceKm: float, source: string, distanceSource: string}
     */
    public function toArray(): array
    {
        return [
            'price' => $this->price,
            'low' => $this->low,
            'high' => $this->high,
            'distanceKm' => round($this->distanceKm),
            'source' => $this->source,
            'distanceSource' => $this->distanceSource,
        ];
    }
}
