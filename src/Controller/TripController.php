<?php

namespace App\Controller;

use App\Entity\Trip;
use App\Entity\User;
use App\Exception\BookingException;
use App\Repository\CityRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Service\BookingService;
use App\Service\MapRouteBuilder;
use App\Service\TripOffer;
use App\Service\TripSearch;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class TripController extends AbstractController
{
    use QueryParamTrait;

    #[Route('/trips', name: 'app_trip_search', methods: ['GET'])]
    public function search(
        Request $request,
        CityRepository $cities,
        TripSearch $tripSearch,
        ReviewRepository $reviews,
        MapRouteBuilder $mapRoutes,
    ): Response {
        $fromId = $this->intParam($request, 'from');
        $toId = $this->intParam($request, 'to');
        $from = null !== $fromId ? $cities->find($fromId) : null;
        $to = null !== $toId ? $cities->find($toId) : null;
        $date = $this->dateParam($request, 'date');
        $seats = min(BookingService::MAX_SEATS_PER_BOOKING, max(1, $this->intParam($request, 'seats') ?? 1));

        // Même ville au départ et à l'arrivée : la recherche n'a pas de sens, on ignore l'arrivée.
        if (null !== $from && $from === $to) {
            $to = null;
        }

        $offers = $tripSearch->search($from, $to, $date, $seats);

        return $this->render('trip/search.html.twig', [
            'cities' => $cities->findAllOrdered(),
            'offers' => $offers,
            'ratings' => $reviews->getRatingSummaries(array_map(static fn (TripOffer $offer) => $offer->trip->getDriver(), $offers)),
            'criteria' => ['from' => $from, 'to' => $to, 'date' => $date, 'seats' => $seats],
            'map_routes' => $mapRoutes->fromOffers($offers, $request->getLocale()),
        ]);
    }

    #[Route('/trips/{id}', name: 'app_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Trip $trip,
        Request $request,
        ReviewRepository $reviews,
        TripRepository $trips,
        ClockInterface $clock,
        MapRouteBuilder $mapRoutes,
    ): Response {
        $now = $clock->now();
        $stops = $trip->getOrderedStops();

        $fromStop = $trip->getStopById($this->intParam($request, 'from') ?? 0) ?? $stops[0];
        $toStop = $trip->getStopById($this->intParam($request, 'to') ?? 0) ?? $stops[\count($stops) - 1];
        if ($fromStop->getPosition() >= $toStop->getPosition()) {
            $fromStop = $stops[0];
            $toStop = $stops[\count($stops) - 1];
        }

        $driver = $trip->getDriver();
        $availability = $trip->getAvailabilityPerSegment();
        $offer = TripOffer::forPortion($trip, $fromStop, $toStop);

        return $this->render('trip/show.html.twig', [
            'trip' => $trip,
            'stops' => $stops,
            'offer' => $offer,
            'availability' => $availability,
            'bookable' => !$trip->isCancelled() && $stops[\count($stops) - 2]->getScheduledAt() > $now,
            'departed' => $trip->hasDeparted($now),
            'now' => $now,
            'is_owner' => $this->getUser() === $driver,
            'driver_rating' => $reviews->getRatingSummary($driver),
            'driver_trips' => $trips->countFinishedByDriver($driver, $now),
            'map_routes' => [$mapRoutes->fromOffer($offer, $request->getLocale())],
            'booking_data' => [
                'stops' => array_map(static fn ($stop): array => [
                    'id' => $stop->getId(),
                    'position' => $stop->getPosition(),
                    'price' => (int) $stop->getPriceFromPrevious(),
                    'departed' => $stop->getScheduledAt() <= $now,
                ], $stops),
                'available' => $availability,
                'maxSeats' => BookingService::MAX_SEATS_PER_BOOKING,
            ],
        ]);
    }

    /**
     * Point d'entrée « se connecter pour réserver » : cette adresse est protégée,
     * Symfony y ramène donc le visiteur après sa connexion, puis on le renvoie
     * sur le trajet avec la portion qu'il avait choisie.
     */
    #[Route('/bookings/new/{id}', name: 'app_trip_book_start', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function bookStart(int $id, Request $request): Response
    {
        return $this->redirectToRoute('app_trip_show', array_filter([
            'id' => $id,
            'from' => $this->intParam($request, 'from'),
            'to' => $this->intParam($request, 'to'),
        ]));
    }

    #[Route('/trips/{id}/book', name: 'app_trip_book', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function book(int $id, Request $request, BookingService $bookingService, TranslatorInterface $translator): Response
    {
        $fromStopId = $request->request->getInt('from');
        $toStopId = $request->request->getInt('to');
        $back = ['id' => $id, 'from' => $fromStopId, 'to' => $toStopId];

        if (!$this->isCsrfTokenValid('book'.$id, $request->request->getString('_token'))) {
            $this->addFlash('error', 'flash.invalid_token');

            return $this->redirectToRoute('app_trip_show', $back);
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $bookingService->book($id, $user, $fromStopId, $toStopId, $request->request->getInt('seats', 1));
        } catch (BookingException $e) {
            $this->addFlash('error', $translator->trans($e->messageKey, $e->parameters));

            return $this->redirectToRoute('app_trip_show', $back);
        }

        $this->addFlash('success', 'flash.booked');

        return $this->redirectToRoute('app_booking_index');
    }
}
