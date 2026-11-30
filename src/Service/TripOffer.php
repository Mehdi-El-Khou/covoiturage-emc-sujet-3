<?php

namespace App\Service;

use App\Entity\Stop;
use App\Entity\Trip;

/**
 * Un trajet vu depuis une recherche : la portion qui intéresse le passager,
 * son prix par place et le nombre de places encore réservables dessus.
 */
final class TripOffer
{
    public function __construct(
        public readonly Trip $trip,
        public readonly Stop $fromStop,
        public readonly Stop $toStop,
        public readonly int $price,
        public readonly int $availableSeats,
    ) {
    }

    public static function forPortion(Trip $trip, Stop $fromStop, Stop $toStop): self
    {
        return new self(
            $trip,
            $fromStop,
            $toStop,
            $trip->getPrice($fromStop, $toStop),
            $trip->getAvailableSeats($fromStop, $toStop),
        );
    }

    public function isPartial(): bool
    {
        return $this->fromStop !== $this->trip->getDepartureStop()
            || $this->toStop !== $this->trip->getArrivalStop();
    }

    public function getIntermediateStopsCount(): int
    {
        return max(0, $this->toStop->getPosition() - $this->fromStop->getPosition() - 1);
    }

    public function getDurationMinutes(): int
    {
        return (int) round(($this->toStop->getScheduledAt()->getTimestamp() - $this->fromStop->getScheduledAt()->getTimestamp()) / 60);
    }
}
