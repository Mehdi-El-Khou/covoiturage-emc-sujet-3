<?php

namespace App\Tests\Service;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Stop;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Enum\BookingStatus;
use App\Exception\BookingException;
use App\Repository\BookingRepository;
use App\Service\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Règles de réservation, d'annulation et d'avis, vérifiées contre la vraie base
 * de test. Chaque test s'exécute dans une transaction annulée à la fin : la base
 * n'est pas modifiée.
 *
 * Trajet utilisé : Agadir 08:00 → Essaouira 10:45 (70 MAD) → Marrakech 13:30 (80 MAD),
 * le 10 juin 2030, avec 2 places. L'horloge de test démarre le 1er juin 2030.
 */
final class BookingServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private MockClock $clock;
    private BookingService $service;
    private User $driver;
    private Trip $trip;
    private int $userCounter = 0;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->clock = new MockClock('2030-06-01 08:00:00', 'Africa/Casablanca');

        /** @var BookingRepository $bookings */
        $bookings = $this->em->getRepository(Booking::class);
        $this->service = new BookingService($this->em, $bookings, $this->clock);

        $this->driver = $this->createUser();
        $this->trip = $this->createTrip(2);
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        while ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    // ----- Réservation ------------------------------------------------------

    public function testAPassengerPaysOnlyForThePortionBooked(): void
    {
        $booking = $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(1), 1);

        self::assertSame(70, $booking->getTotalPrice());
        self::assertSame(BookingStatus::Confirmed, $booking->getStatus());
        self::assertNotNull($booking->getId());
        self::assertStringStartsWith('RIH-', $booking->getPaymentReference());
    }

    public function testThePriceIsMultipliedByTheNumberOfSeats(): void
    {
        $booking = $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 2);

        self::assertSame(300, $booking->getTotalPrice());
    }

    public function testTheSameSeatIsSoldOnTwoSuccessivePortions(): void
    {
        $trip = $this->createTrip(1);
        $stops = $trip->getOrderedStops();

        $this->service->book((int) $trip->getId(), $this->createUser(), (int) $stops[0]->getId(), (int) $stops[1]->getId(), 1);
        $second = $this->service->book((int) $trip->getId(), $this->createUser(), (int) $stops[1]->getId(), (int) $stops[2]->getId(), 1);

        self::assertSame(BookingStatus::Confirmed, $second->getStatus());

        // La place est maintenant prise sur tout le trajet : une troisième personne est refusée.
        $this->expectBookingError('booking.error.not_enough_seats');
        $this->service->book((int) $trip->getId(), $this->createUser(), (int) $stops[0]->getId(), (int) $stops[2]->getId(), 1);
    }

    public function testOverbookingASegmentIsRefused(): void
    {
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 2);

        try {
            $this->service->book($this->tripId(), $this->createUser(), $this->stopId(1), $this->stopId(2), 1);
            self::fail('The second booking should have been refused.');
        } catch (BookingException $e) {
            self::assertSame('booking.error.not_enough_seats', $e->messageKey);
            self::assertSame(['%available%' => 0], $e->parameters);
        }

        self::assertCount(1, $this->em->getRepository(Booking::class)->findBy(['trip' => $this->trip]));
    }

    public function testAskingForMoreSeatsThanAvailableIsRefused(): void
    {
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(1), 1);

        $this->expectBookingError('booking.error.not_enough_seats');
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 2);
    }

    public function testADriverCannotBookTheirOwnTrip(): void
    {
        $this->expectBookingError('booking.error.own_trip');
        $this->service->book($this->tripId(), $this->driver, $this->stopId(0), $this->stopId(2), 1);
    }

    public function testAPortionMustGoForward(): void
    {
        $this->expectBookingError('booking.error.invalid_portion');
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(2), $this->stopId(0), 1);
    }

    public function testAStopFromAnotherTripIsRefused(): void
    {
        $other = $this->createTrip(2);

        $this->expectBookingError('booking.error.invalid_portion');
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), (int) $other->getOrderedStops()[2]->getId(), 1);
    }

    public function testZeroSeatsIsRefused(): void
    {
        $this->expectBookingError('booking.error.invalid_seats');
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 0);
    }

    public function testAnUnknownTripIsRefused(): void
    {
        $this->expectBookingError('booking.error.trip_not_found');
        $this->service->book(0, $this->createUser(), 1, 2, 1);
    }

    public function testBoardingAtAStopAlreadyPassedIsRefusedButLaterPortionsRemainOpen(): void
    {
        // Le jour du trajet à 09:00 : la voiture a quitté Agadir, pas encore Essaouira.
        $this->clock->modify('2030-06-10 09:00:00');

        $booking = $this->service->book($this->tripId(), $this->createUser(), $this->stopId(1), $this->stopId(2), 1);
        self::assertSame(80, $booking->getTotalPrice());

        $this->expectBookingError('booking.error.departed');
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(1), 1);
    }

    public function testACancelledTripCannotBeBooked(): void
    {
        $this->service->cancelTripByDriver($this->trip, $this->driver);

        $this->expectBookingError('booking.error.trip_cancelled');
        $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 1);
    }

    // ----- Annulation par le passager ---------------------------------------

    public function testCancellingMoreThanADayBeforeRefundsEverythingAndFreesTheSeats(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(2), 2);

        $this->service->cancelByPassenger($booking, $passenger);

        self::assertSame(BookingStatus::CancelledByPassenger, $booking->getStatus());
        self::assertSame(300, $booking->getRefundAmount());

        // Les deux places sont de nouveau réservables.
        $again = $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 2);
        self::assertSame(BookingStatus::Confirmed, $again->getStatus());
    }

    public function testCancellingBetweenTwoAndTwentyFourHoursBeforeRefundsHalf(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(2), 1);

        $this->clock->modify('2030-06-10 03:00:00');
        $this->service->cancelByPassenger($booking, $passenger);

        self::assertSame(75, $booking->getRefundAmount());
    }

    public function testCancellingLessThanTwoHoursBeforeRefundsNothing(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(2), 1);

        $this->clock->modify('2030-06-10 07:00:00');
        $this->service->cancelByPassenger($booking, $passenger);

        self::assertSame(BookingStatus::CancelledByPassenger, $booking->getStatus());
        self::assertSame(0, $booking->getRefundAmount());
    }

    public function testTheRefundDelayIsCountedFromThePassengersOwnBoardingStop(): void
    {
        // Montée à Essaouira à 10:45 : à 08:30 le trajet est parti, mais il reste plus de 2 h.
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(1), $this->stopId(2), 1);

        $this->clock->modify('2030-06-10 08:30:00');
        $this->service->cancelByPassenger($booking, $passenger);

        self::assertSame(40, $booking->getRefundAmount());
    }

    public function testCancellingAfterBoardingTimeIsRefused(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(2), 1);

        $this->clock->modify('2030-06-10 08:05:00');

        $this->expectBookingError('booking.error.too_late_to_cancel');
        $this->service->cancelByPassenger($booking, $passenger);
    }

    public function testABookingCanOnlyBeCancelledByItsPassengerAndOnlyOnce(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(2), 1);

        try {
            $this->service->cancelByPassenger($booking, $this->createUser());
            self::fail('Someone else cancelled the booking.');
        } catch (BookingException $e) {
            self::assertSame('booking.error.not_yours', $e->messageKey);
        }

        $this->service->cancelByPassenger($booking, $passenger);

        $this->expectBookingError('booking.error.already_cancelled');
        $this->service->cancelByPassenger($booking, $passenger);
    }

    // ----- Annulation par le conducteur -------------------------------------

    public function testADriverCancellationRefundsEveryPassengerInFull(): void
    {
        $first = $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(1), 1);
        $second = $this->service->book($this->tripId(), $this->createUser(), $this->stopId(0), $this->stopId(2), 1);
        $this->em->refresh($this->trip);

        // Même à une heure du départ, là où un passager n'aurait droit à rien.
        $this->clock->modify('2030-06-10 07:00:00');
        $cancelled = $this->service->cancelTripByDriver($this->trip, $this->driver);

        self::assertSame(2, $cancelled);
        self::assertTrue($this->trip->isCancelled());
        self::assertSame(BookingStatus::CancelledByDriver, $first->getStatus());
        self::assertSame(70, $first->getRefundAmount());
        self::assertSame(150, $second->getRefundAmount());
    }

    public function testOnlyTheDriverCanCancelATripAndOnlyBeforeDeparture(): void
    {
        try {
            $this->service->cancelTripByDriver($this->trip, $this->createUser());
            self::fail('Someone else cancelled the trip.');
        } catch (BookingException $e) {
            self::assertSame('trip.error.not_yours', $e->messageKey);
        }

        $this->clock->modify('2030-06-10 09:00:00');

        $this->expectBookingError('trip.error.already_departed');
        $this->service->cancelTripByDriver($this->trip, $this->driver);
    }

    // ----- Avis -------------------------------------------------------------

    public function testNoReviewBeforeThePortionIsCompleted(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(1), 1);

        // Pendant le trajet, avant la descente à Essaouira (10:45).
        $this->clock->modify('2030-06-10 10:00:00');

        self::assertNull($this->service->getReviewTarget($booking, $passenger));
        self::assertNull($this->service->getReviewTarget($booking, $this->driver));

        $this->expectBookingError('review.error.not_allowed');
        $this->service->createReview($booking, $passenger);
    }

    public function testAfterTheTripPassengerAndDriverRateEachOtherOnce(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(1), 1);

        $this->clock->modify('2030-06-10 11:00:00');

        self::assertSame($this->driver, $this->service->getReviewTarget($booking, $passenger));
        self::assertSame($passenger, $this->service->getReviewTarget($booking, $this->driver));
        self::assertNull($this->service->getReviewTarget($booking, $this->createUser()), 'A stranger cannot review.');

        $review = $this->service->createReview($booking, $passenger)->setRating(5);
        $this->em->persist($review);
        $this->em->flush();
        $this->em->refresh($booking);

        self::assertSame($this->driver, $review->getTarget());
        self::assertNull($this->service->getReviewTarget($booking, $passenger), 'A second review is refused.');
        self::assertSame($passenger, $this->service->getReviewTarget($booking, $this->driver), 'The driver can still review.');
    }

    public function testDriverStartAndFinishUnlockReviewsBeforeScheduledArrival(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(1), 1);

        // Avant l'heure prévue : pas encore d'avis.
        $this->clock->modify('2030-06-10 07:30:00');
        self::assertNull($this->service->getReviewTarget($booking, $passenger));

        $this->service->startTripByDriver($this->trip, $this->driver);
        self::assertNotNull($this->trip->getStartedAt());
        self::assertNull($this->service->getReviewTarget($booking, $passenger), 'Pendant le trajet, pas d\'avis.');

        $this->service->finishTripByDriver($this->trip, $this->driver);
        self::assertTrue($this->trip->isFinished($this->clock->now()));
        self::assertSame($this->driver, $this->service->getReviewTarget($booking, $passenger));
        self::assertSame($passenger, $this->service->getReviewTarget($booking, $this->driver));
    }

    public function testACancelledBookingCannotBeReviewed(): void
    {
        $passenger = $this->createUser();
        $booking = $this->service->book($this->tripId(), $passenger, $this->stopId(0), $this->stopId(1), 1);
        $this->service->cancelByPassenger($booking, $passenger);

        $this->clock->modify('2030-06-11 08:00:00');

        self::assertNull($this->service->getReviewTarget($booking, $passenger));
        self::assertNull($this->service->getReviewTarget($booking, $this->driver));
    }

    // ----- Outils -----------------------------------------------------------

    private function expectBookingError(string $messageKey): void
    {
        $this->expectException(BookingException::class);
        $this->expectExceptionMessage($messageKey);
    }

    private function tripId(): int
    {
        return (int) $this->trip->getId();
    }

    private function stopId(int $position): int
    {
        return (int) $this->trip->getOrderedStops()[$position]->getId();
    }

    private function createUser(): User
    {
        $n = ++$this->userCounter;
        $user = (new User())
            ->setEmail(sprintf('test-%d-%s@example.test', $n, bin2hex(random_bytes(4))))
            ->setFirstName('Test')
            ->setLastName('User '.$n)
            ->setPassword('not-used');

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function createTrip(int $seats): Trip
    {
        $suffix = bin2hex(random_bytes(4));
        $vehicle = (new Vehicle())
            ->setOwner($this->driver)
            ->setBrand('Dacia')
            ->setModel('Logan')
            ->setPlate('12345-A-'.substr($suffix, -2))
            ->setSeats(4);
        $this->em->persist($vehicle);

        $trip = (new Trip())->setDriver($this->driver)->setVehicle($vehicle)->setSeatsTotal($seats);

        $stops = [['A', '08:00', 0], ['B', '10:45', 70], ['C', '13:30', 80]];
        foreach ($stops as [$name, $time, $price]) {
            $city = new City('Test '.$name.' '.$suffix, 'Test '.$name, 'Test '.$name, 30.0, -9.0);
            $this->em->persist($city);
            $trip->addStop(new Stop($city, new \DateTimeImmutable('2030-06-10 '.$time, new \DateTimeZone('Africa/Casablanca')), $price));
        }

        $this->em->persist($trip);
        $this->em->flush();

        return $trip;
    }
}
