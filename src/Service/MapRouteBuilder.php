<?php

namespace App\Service;

use App\Entity\City;
use App\Entity\Trip;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Prépare les trajets pour la carte Leaflet (villes, horaires, prix, tracé OSRM).
 */
final class MapRouteBuilder
{
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly RoadRouter $roadRouter,
    ) {
    }

    /**
     * @param iterable<TripOffer> $offers
     *
     * @return list<array<string, mixed>>
     */
    public function fromOffers(iterable $offers, string $locale): array
    {
        $routes = [];
        foreach ($offers as $offer) {
            $routes[] = $this->fromOffer($offer, $locale);
        }

        return $routes;
    }

    /** @return array<string, mixed> */
    public function fromOffer(TripOffer $offer, string $locale): array
    {
        $trip = $offer->trip;
        $stops = [];
        $cities = [];
        foreach ($trip->getOrderedStops() as $stop) {
            $city = $stop->getCity();
            if ($city instanceof City) {
                $cities[] = $city;
            }
            $at = $stop->getScheduledAt();
            $stops[] = [
                'name' => $city?->getLabel($locale) ?? '',
                'lat' => $city?->getLatitude() ?? 0.0,
                'lng' => $city?->getLongitude() ?? 0.0,
                'time' => $at->format('H:i'),
                'date' => $at->format('d/m'),
                'price' => (int) $stop->getPriceFromPrevious(),
            ];
        }

        $road = $this->roadRouter->alongCities($cities);
        $driver = $trip->getDriver();

        return [
            'id' => $trip->getId(),
            'url' => $this->urls->generate('app_trip_show', [
                'id' => $trip->getId(),
                'from' => $offer->fromStop->getId(),
                'to' => $offer->toStop->getId(),
            ]),
            'stops' => $stops,
            'geometry' => $road['geometry'],
            'distanceKm' => $road['distance_km'],
            'distanceSource' => $road['source'],
            'from' => $offer->fromStop->getCity()?->getLabel($locale),
            'to' => $offer->toStop->getCity()?->getLabel($locale),
            'fromTime' => $offer->fromStop->getScheduledAt()->format('H:i'),
            'toTime' => $offer->toStop->getScheduledAt()->format('H:i'),
            'date' => $offer->fromStop->getScheduledAt()->format('d/m/Y'),
            'price' => $offer->price,
            'seats' => $offer->availableSeats,
            'driver' => $driver?->getDisplayName() ?? '',
            'duration' => $offer->getDurationMinutes(),
            'partial' => $offer->isPartial(),
        ];
    }

    /** @return array<string, mixed> */
    public function fromTrip(Trip $trip, string $locale, ?TripOffer $offer = null): array
    {
        if (null === $offer) {
            $from = $trip->getDepartureStop();
            $to = $trip->getArrivalStop();
            if (null === $from || null === $to) {
                return ['id' => $trip->getId(), 'stops' => [], 'geometry' => [], 'url' => '', 'price' => 0, 'seats' => 0, 'driver' => '', 'duration' => 0, 'partial' => false];
            }
            $offer = TripOffer::forPortion($trip, $from, $to);
        }

        return $this->fromOffer($offer, $locale);
    }
}
