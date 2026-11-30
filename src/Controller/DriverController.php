<?php

namespace App\Controller;

use App\Entity\Stop;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Exception\BookingException;
use App\Form\TripType;
use App\Form\VehicleType;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Service\BookingService;
use App\Service\ModeContext;
use App\Service\VehiclePhotoUploader;
use App\Service\VehicleVisionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Espace conducteur : véhicules, publication et suivi des trajets.
 * Tout /driver exige d'être connecté (voir access_control).
 */
#[Route('/driver')]
final class DriverController extends AbstractController
{
    #[Route('', name: 'app_driver_dashboard', methods: ['GET'])]
    public function dashboard(TripRepository $trips, ReviewRepository $reviews, ModeContext $mode, ClockInterface $clock): Response
    {
        $mode->set(ModeContext::DRIVER);

        /** @var User $user */
        $user = $this->getUser();
        $now = $clock->now();

        $upcoming = [];
        $past = [];
        $bookedSeats = 0;
        $expectedRevenue = 0;

        foreach ($trips->findByDriver($user) as $trip) {
            if (!$trip->isCancelled() && !$trip->isFinished($now)) {
                $upcoming[] = $trip;
                $bookedSeats += $trip->getBookedSeatsCount();
                $expectedRevenue += $trip->getExpectedRevenue();
            } else {
                $past[] = $trip;
            }
        }

        return $this->render('driver/dashboard.html.twig', [
            // Les trajets à venir se lisent du plus proche au plus lointain.
            'upcoming' => array_reverse($upcoming),
            'past' => $past,
            'booked_seats' => $bookedSeats,
            'expected_revenue' => $expectedRevenue,
            'rating' => $reviews->getRatingSummary($user),
            'has_vehicle' => !$user->getVehicles()->isEmpty(),
            'now' => $now,
        ]);
    }

    #[Route('/trips/new', name: 'app_driver_trip_new', methods: ['GET', 'POST'])]
    public function newTrip(Request $request, EntityManagerInterface $em, ClockInterface $clock, TranslatorInterface $translator): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $vehicle = $user->getVehicles()->first();
        if (false === $vehicle) {
            $this->addFlash('info', 'flash.vehicle_needed');

            return $this->redirectToRoute('app_driver_vehicles');
        }

        $trip = new Trip();
        $trip->setDriver($user);
        $trip->setVehicle($vehicle);
        $trip->setSeatsTotal(min(3, (int) $vehicle->getSeats()));
        $trip->addStop(new Stop());
        $trip->addStop(new Stop());

        $form = $this->createForm(TripType::class, $trip, [
            'driver' => $user,
            'locale' => $request->getLocale(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $trip->renumberStops();

            if ($trip->getDepartureAt() <= $clock->now()) {
                $form->get('stops')->addError(new FormError($translator->trans('trip.stops.past', [], 'validators')));
            } else {
                $em->persist($trip);
                $em->flush();

                $this->addFlash('success', 'flash.trip_published');

                return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
            }
        }

        return $this->render('driver/trip_new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/trips/{id}', name: 'app_driver_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showTrip(Trip $trip, BookingService $bookingService, ClockInterface $clock): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if ($trip->getDriver() !== $user) {
            throw $this->createAccessDeniedException();
        }

        $now = $clock->now();
        $rows = [];
        foreach ($trip->getBookings() as $booking) {
            $rows[] = [
                'booking' => $booking,
                'can_review' => null !== $bookingService->getReviewTarget($booking, $user),
                'my_review' => $booking->getReviewBy($user),
            ];
        }

        $finished = $trip->isFinished($now);

        return $this->render('driver/trip_show.html.twig', [
            'trip' => $trip,
            'stops' => $trip->getOrderedStops(),
            'availability' => $trip->getAvailabilityPerSegment(),
            'rows' => $rows,
            'can_cancel' => !$trip->isCancelled() && !$trip->hasDeparted($now),
            'can_start' => !$trip->isCancelled() && null === $trip->getStartedAt() && !$finished,
            'can_finish' => !$trip->isCancelled() && !$finished && (null !== $trip->getStartedAt() || $trip->hasDeparted($now)),
            'finished' => $finished,
        ]);
    }

    #[Route('/trips/{id}/start', name: 'app_driver_trip_start', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function startTrip(Trip $trip, Request $request, BookingService $bookingService): Response
    {
        if (!$this->isCsrfTokenValid('start-trip'.$trip->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'flash.invalid_token');

            return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $bookingService->startTripByDriver($trip, $user);
            $this->addFlash('success', 'flash.trip_started');
        } catch (BookingException $e) {
            $this->addFlash('error', $e->messageKey);
        }

        return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
    }

    #[Route('/trips/{id}/finish', name: 'app_driver_trip_finish', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function finishTrip(Trip $trip, Request $request, BookingService $bookingService): Response
    {
        if (!$this->isCsrfTokenValid('finish-trip'.$trip->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'flash.invalid_token');

            return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $bookingService->finishTripByDriver($trip, $user);
            $this->addFlash('success', 'flash.trip_finished');
        } catch (BookingException $e) {
            $this->addFlash('error', $e->messageKey);
        }

        return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
    }

    #[Route('/trips/{id}/cancel', name: 'app_driver_trip_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancelTrip(Trip $trip, Request $request, BookingService $bookingService): Response
    {
        if (!$this->isCsrfTokenValid('cancel-trip'.$trip->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'flash.invalid_token');

            return $this->redirectToRoute('app_driver_dashboard');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $bookingService->cancelTripByDriver($trip, $user);
            $this->addFlash('success', 'flash.trip_cancelled');        } catch (BookingException $e) {
            $this->addFlash('error', $e->messageKey);
        }

        return $this->redirectToRoute('app_driver_dashboard');
    }

    #[Route('/vehicles', name: 'app_driver_vehicles', methods: ['GET', 'POST'])]
    public function vehicles(
        Request $request,
        EntityManagerInterface $em,
        VehiclePhotoUploader $photos,
        VehicleVisionChecker $vision,
        TranslatorInterface $translator,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $vehicle = new Vehicle();
        $vehicle->setOwner($user);

        $form = $this->createForm(VehicleType::class, $vehicle);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $front */
            $front = $form->get('photoFrontFile')->getData();
            /** @var UploadedFile|null $rear */
            $rear = $form->get('photoRearFile')->getData();
            /** @var UploadedFile|null $cardRecto */
            $cardRecto = $form->get('registrationCardRectoFile')->getData();
            /** @var UploadedFile|null $cardVerso */
            $cardVerso = $form->get('registrationCardVersoFile')->getData();

            if (
                $front instanceof UploadedFile
                && $rear instanceof UploadedFile
                && $cardRecto instanceof UploadedFile
                && $cardVerso instanceof UploadedFile
            ) {
                $check = $vision->check(
                    $front,
                    $rear,
                    $cardRecto,
                    $cardVerso,
                    (string) $vehicle->getBrand(),
                    (string) $vehicle->getModel(),
                    (string) $vehicle->getPlate(),
                );

                foreach ($check->errors as $key) {
                    $form->addError(new FormError($translator->trans($key, [], 'validators')));
                }

                if ($check->accepted && !$form->getErrors(true)->count()) {
                    $photos->uploadFront($front, $vehicle);
                    $photos->uploadRear($rear, $vehicle);
                    $photos->uploadRegistrationRecto($cardRecto, $vehicle);
                    $photos->uploadRegistrationVerso($cardVerso, $vehicle);
                    $em->persist($vehicle);
                    $em->flush();

                    foreach ($check->warnings as $key) {
                        $this->addFlash('warning', $key);
                    }
                    $this->addFlash('success', 'flash.vehicle_added');

                    return $this->redirectToRoute('app_driver_vehicles');
                }
            }
        }

        return $this->render('driver/vehicles.html.twig', [
            'form' => $form,
            'vehicles' => $user->getVehicles(),
        ]);
    }

    #[Route('/vehicles/{id}/delete', name: 'app_driver_vehicle_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteVehicle(Vehicle $vehicle, Request $request, EntityManagerInterface $em, TripRepository $trips, VehiclePhotoUploader $photos): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        if ($vehicle->getOwner() !== $user) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('delete-vehicle'.$vehicle->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'flash.invalid_token');
        } elseif ($trips->countByVehicle($vehicle) > 0) {
            // Un véhicule déjà utilisé reste dans l'historique des trajets.
            $this->addFlash('error', 'flash.vehicle_in_use');
        } else {
            $photos->remove($vehicle);
            $em->remove($vehicle);
            $em->flush();
            $this->addFlash('success', 'flash.vehicle_deleted');
        }

        return $this->redirectToRoute('app_driver_vehicles');
    }
}
