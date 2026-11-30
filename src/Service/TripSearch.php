<?php

namespace App\Service;

use App\Entity\City;
use App\Repository\TripRepository;
use Psr\Clock\ClockInterface;

final class TripSearch
{
    public function __construct(
        private readonly TripRepository $trips,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Offres réservables pour une recherche. `date` restreint à une journée ;
     * sans date, tous les départs à venir sont proposés.
     *
     * @return list<TripOffer>
     */
    public function search(?City $from, ?City $to, ?\DateTimeImmutable $date = null, int $seats = 1, ?int $limit = null): array
    {
        $now = $this->clock->now();
        $boardingFrom = $now;
        $boardingBefore = null;

        if (null !== $date) {
            $dayStart = $date->setTime(0, 0);
            $boardingFrom = $dayStart > $now ? $dayStart : $now;
            $boardingBefore = $dayStart->modify('+1 day');
        }

        $offers = [];
        foreach ($this->trips->search($from, $to, $boardingFrom, $boardingBefore) as $trip) {
            $portion = $trip->resolvePortion($from, $to);
            if (null === $portion) {
                continue;
            }

            $offer = TripOffer::forPortion($trip, $portion[0], $portion[1]);
            if ($offer->availableSeats < max(1, $seats)) {
                continue;
            }

            $offers[] = $offer;
            if (null !== $limit && \count($offers) >= $limit) {
                break;
            }
        }

        return $offers;
    }
}
