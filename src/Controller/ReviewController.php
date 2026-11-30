<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\User;
use App\Exception\BookingException;
use App\Form\ReviewType;
use App\Service\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReviewController extends AbstractController
{
    #[Route('/bookings/{id}/review', name: 'app_review_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function new(Booking $booking, Request $request, BookingService $bookingService, EntityManagerInterface $em): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $isDriver = $booking->getTrip()->getDriver() === $user;
        $backRoute = $isDriver ? 'app_driver_trip_show' : 'app_booking_index';
        $backParams = $isDriver ? ['id' => $booking->getTrip()->getId()] : [];

        try {
            $review = $bookingService->createReview($booking, $user);
        } catch (BookingException $e) {
            $this->addFlash('error', $e->messageKey);

            return $this->redirectToRoute($backRoute, $backParams);
        }

        $form = $this->createForm(ReviewType::class, $review);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($review);
            $em->flush();

            $this->addFlash('success', 'flash.review_saved');

            return $this->redirectToRoute($backRoute, $backParams);
        }

        return $this->render('review/new.html.twig', [
            'form' => $form,
            'booking' => $booking,
            'target' => $review->getTarget(),
            'back_url' => $this->generateUrl($backRoute, $backParams),
        ]);
    }
}
