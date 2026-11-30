<?php

namespace App\Controller;

use App\Domain\RefundPolicy;
use App\Entity\Booking;
use App\Entity\User;
use App\Exception\BookingException;
use App\Repository\BookingRepository;
use App\Service\BookingService;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/bookings')]
final class BookingController extends AbstractController
{
    #[Route('', name: 'app_booking_index', methods: ['GET'])]
    public function index(BookingRepository $bookings, BookingService $bookingService, ClockInterface $clock): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $now = $clock->now();

        $upcoming = [];
        $past = [];

        foreach ($bookings->findByPassenger($user) as $booking) {
            $canCancel = $booking->isActive() && !$booking->hasStarted($now);
            $row = [
                'booking' => $booking,
                'can_cancel' => $canCancel,
                'refund_percent' => $canCancel
                    ? RefundPolicy::passengerRefundPercent($booking->getFromStop()->getScheduledAt(), $now)
                    : null,
                'can_review' => null !== $bookingService->getReviewTarget($booking, $user),
                'my_review' => $booking->getReviewBy($user),
                'completed' => $booking->isCompleted($now),
            ];

            if ($booking->isActive() && !$booking->isCompleted($now)) {
                $upcoming[] = $row;
            } else {
                $past[] = $row;
            }
        }

        return $this->render('booking/index.html.twig', [
            // Les réservations à venir se lisent de la plus proche à la plus lointaine.
            'upcoming' => array_reverse($upcoming),
            'past' => $past,
        ]);
    }

    #[Route('/{id}/cancel', name: 'app_booking_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(Booking $booking, Request $request, BookingService $bookingService): Response
    {
        if (!$this->isCsrfTokenValid('cancel-booking'.$booking->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'flash.invalid_token');

            return $this->redirectToRoute('app_booking_index');
        }

        /** @var User $user */
        $user = $this->getUser();

        try {
            $bookingService->cancelByPassenger($booking, $user);
            $this->addFlash('success', 'flash.booking_cancelled');
        } catch (BookingException $e) {
            $this->addFlash('error', $e->messageKey);
        }

        return $this->redirectToRoute('app_booking_index');
    }
}
