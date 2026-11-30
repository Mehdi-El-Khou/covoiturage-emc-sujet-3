<?php

namespace App\Service;

use App\Domain\RefundPolicy;
use App\Domain\SeatCalculator;
use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use App\Exception\BookingException;
use App\Repository\BookingRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Toutes les règles de réservation, d'annulation et d'avis passent par ici.
 */
final class BookingService
{
    public const MAX_SEATS_PER_BOOKING = 8;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BookingRepository $bookings,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Réserve `seats` places de l'étape `fromStopId` à l'étape `toStopId`.
     *
     * Anti-surréservation : le trajet est verrouillé en base (SELECT … FOR UPDATE)
     * pendant toute la transaction. Deux réservations simultanées sur le même
     * trajet passent donc l'une après l'autre, et la seconde recalcule les places
     * libres en tenant compte de la première.
     *
     * @throws BookingException si une règle métier refuse la réservation
     */
    public function book(int $tripId, User $passenger, int $fromStopId, int $toStopId, int $seats): Booking
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $trip = $this->em->find(Trip::class, $tripId, LockMode::PESSIMISTIC_WRITE);
            if (null === $trip) {
                throw new BookingException('booking.error.trip_not_found');
            }

            $now = $this->clock->now();

            if ($trip->isCancelled()) {
                throw new BookingException('booking.error.trip_cancelled');
            }

            if ($trip->getDriver() === $passenger) {
                throw new BookingException('booking.error.own_trip');
            }

            $fromStop = $trip->getStopById($fromStopId);
            $toStop = $trip->getStopById($toStopId);
            if (null === $fromStop || null === $toStop || $fromStop->getPosition() >= $toStop->getPosition()) {
                throw new BookingException('booking.error.invalid_portion');
            }

            if ($fromStop->getScheduledAt() <= $now) {
                throw new BookingException('booking.error.departed');
            }

            if ($seats < 1 || $seats > self::MAX_SEATS_PER_BOOKING) {
                throw new BookingException('booking.error.invalid_seats');
            }

            $available = SeatCalculator::available(
                (int) $trip->getSeatsTotal(),
                $trip->getStops()->count(),
                $this->bookings->findOccupations($trip),
                $fromStop->getPosition(),
                $toStop->getPosition(),
            );

            if ($seats > $available) {
                throw new BookingException('booking.error.not_enough_seats', ['%available%' => $available]);
            }

            $booking = new Booking(
                $trip,
                $passenger,
                $fromStop,
                $toStop,
                $seats,
                $trip->getPrice($fromStop, $toStop) * $seats,
                $now,
            );

            $this->em->persist($booking);
            $this->em->flush();
            $connection->commit();

            return $booking;
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }
    }

    /**
     * Annulation par le passager. Possible jusqu'à l'heure de sa montée ; le
     * remboursement (simulé) dépend du délai restant, voir RefundPolicy.
     *
     * @throws BookingException
     */
    public function cancelByPassenger(Booking $booking, User $passenger): void
    {
        $now = $this->clock->now();

        if ($booking->getPassenger() !== $passenger) {
            throw new BookingException('booking.error.not_yours');
        }

        if (!$booking->isActive()) {
            throw new BookingException('booking.error.already_cancelled');
        }

        if ($booking->hasStarted($now)) {
            throw new BookingException('booking.error.too_late_to_cancel');
        }

        $refund = RefundPolicy::passengerRefundAmount(
            $booking->getTotalPrice(),
            $booking->getFromStop()->getScheduledAt(),
            $now,
        );

        $booking->cancel(BookingStatus::CancelledByPassenger, $refund, $now);
        $this->em->flush();
    }

    /**
     * Annulation du trajet entier par le conducteur, possible jusqu'au départ.
     * Toutes les réservations actives sont annulées et remboursées à 100 %.
     *
     * @return int nombre de réservations annulées
     *
     * @throws BookingException
     */
    public function cancelTripByDriver(Trip $trip, User $driver): int
    {
        $now = $this->clock->now();

        if ($trip->getDriver() !== $driver) {
            throw new BookingException('trip.error.not_yours');
        }

        if ($trip->isCancelled()) {
            throw new BookingException('trip.error.already_cancelled');
        }

        if ($trip->hasDeparted($now)) {
            throw new BookingException('trip.error.already_departed');
        }

        $cancelled = 0;
        foreach ($trip->getActiveBookings() as $booking) {
            $booking->cancel(
                BookingStatus::CancelledByDriver,
                RefundPolicy::driverCancellationRefundAmount($booking->getTotalPrice()),
                $now,
            );
            ++$cancelled;
        }

        $trip->cancel($now);
        $this->em->flush();

        return $cancelled;
    }

    /**
     * Le conducteur confirme le départ réel du trajet (bloque alors les annulations).
     *
     * @throws BookingException
     */
    public function startTripByDriver(Trip $trip, User $driver): void
    {
        if ($trip->getDriver() !== $driver) {
            throw new BookingException('trip.error.not_yours');
        }

        if ($trip->isCancelled()) {
            throw new BookingException('trip.error.already_cancelled');
        }

        if ($trip->isFinished($this->clock->now())) {
            throw new BookingException('trip.error.already_finished');
        }

        if (null !== $trip->getStartedAt()) {
            throw new BookingException('trip.error.already_departed');
        }

        $trip->markStarted($this->clock->now());
        $this->em->flush();
    }

    /**
     * Le conducteur confirme l'arrivée : le trajet est effectué et les avis s'ouvrent.
     *
     * @throws BookingException
     */
    public function finishTripByDriver(Trip $trip, User $driver): void
    {
        if ($trip->getDriver() !== $driver) {
            throw new BookingException('trip.error.not_yours');
        }

        if ($trip->isCancelled()) {
            throw new BookingException('trip.error.already_cancelled');
        }

        if ($trip->isFinished($this->clock->now()) && null !== $trip->getFinishedAt()) {
            throw new BookingException('trip.error.already_finished');
        }

        $trip->markFinished($this->clock->now());
        $this->em->flush();
    }

    /**
     * Qui peut noter qui : après une portion effectuée, le passager note le
     * conducteur et le conducteur note le passager. Renvoie la personne notée,
     * ou null si `author` n'a pas (ou plus) le droit de laisser un avis.
     */
    public function getReviewTarget(Booking $booking, User $author): ?User
    {
        if (!$booking->isCompleted($this->clock->now())) {
            return null;
        }

        if (null !== $booking->getReviewBy($author)) {
            return null;
        }

        $driver = $booking->getTrip()->getDriver();

        if ($booking->getPassenger() === $author) {
            return $driver;
        }

        if ($driver === $author) {
            return $booking->getPassenger();
        }

        return null;
    }

    /**
     * @throws BookingException
     */
    public function createReview(Booking $booking, User $author): Review
    {
        $target = $this->getReviewTarget($booking, $author);
        if (null === $target) {
            throw new BookingException('review.error.not_allowed');
        }

        return new Review($booking, $author, $target, $this->clock->now());
    }
}
