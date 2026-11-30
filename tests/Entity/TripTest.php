<?php

namespace App\Tests\Entity;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Stop;
use App\Entity\Trip;
use App\Entity\User;
use App\Enum\BookingStatus;
use PHPUnit\Framework\TestCase;

/**
 * Règles portées par le trajet lui-même : prix d'une portion, places libres,
 * recherche d'une portion par villes, état « effectué ».
 */
final class TripTest extends TestCase
{
    private City $agadir;
    private City $essaouira;
    private City $marrakech;
    private Trip $trip;

    protected function setUp(): void
    {
        $this->agadir = new City('Agadir', 'Agadir', 'أكادير', 30.42, -9.59);
        $this->essaouira = new City('Essaouira', 'Essaouira', 'الصويرة', 31.50, -9.75);
        $this->marrakech = new City('Marrakech', 'Marrakesh', 'مراكش', 31.62, -7.98);

        $this->trip = (new Trip())->setDriver(new User())->setSeatsTotal(2);
        $this->trip->addStop(new Stop($this->agadir, new \DateTimeImmutable('2030-06-10 08:00'), 0));
        $this->trip->addStop(new Stop($this->essaouira, new \DateTimeImmutable('2030-06-10 10:45'), 70));
        $this->trip->addStop(new Stop($this->marrakech, new \DateTimeImmutable('2030-06-10 13:30'), 80));
    }

    public function testStopsAreNumberedInTheOrderTheyAreAdded(): void
    {
        self::assertSame([0, 1, 2], array_map(static fn (Stop $s): int => $s->getPosition(), $this->trip->getOrderedStops()));
        self::assertSame($this->agadir, $this->trip->getDepartureStop()?->getCity());
        self::assertSame($this->marrakech, $this->trip->getArrivalStop()?->getCity());
    }

    public function testThePriceOfAPortionIsTheSumOfItsSegments(): void
    {
        [$agadir, $essaouira, $marrakech] = $this->trip->getOrderedStops();

        self::assertSame(70, $this->trip->getPrice($agadir, $essaouira));
        self::assertSame(80, $this->trip->getPrice($essaouira, $marrakech));
        self::assertSame(150, $this->trip->getPrice($agadir, $marrakech));
        self::assertSame(150, $this->trip->getFullPrice());
    }

    public function testAPortionIsFoundFromTheSearchedCities(): void
    {
        [$agadir, $essaouira, $marrakech] = $this->trip->getOrderedStops();

        self::assertSame([$essaouira, $marrakech], $this->trip->resolvePortion($this->essaouira, $this->marrakech));
        self::assertSame([$agadir, $marrakech], $this->trip->resolvePortion(null, null));
        self::assertSame([$agadir, $essaouira], $this->trip->resolvePortion(null, $this->essaouira));
    }

    public function testATripInTheWrongDirectionDoesNotMatch(): void
    {
        self::assertNull($this->trip->resolvePortion($this->marrakech, $this->agadir));
        self::assertNull($this->trip->resolvePortion($this->agadir, new City('Rabat', 'Rabat', 'الرباط', 34.02, -6.84)));
    }

    public function testFreeSeatsAreCountedSegmentBySegment(): void
    {
        [$agadir, $essaouira, $marrakech] = $this->trip->getOrderedStops();
        $this->book($agadir, $essaouira, 2);

        self::assertSame([0, 2], $this->trip->getAvailabilityPerSegment());
        self::assertSame(0, $this->trip->getAvailableSeats($agadir, $essaouira));
        self::assertSame(0, $this->trip->getAvailableSeats($agadir, $marrakech));
        self::assertSame(2, $this->trip->getAvailableSeats($essaouira, $marrakech));
    }

    public function testACancelledBookingFreesItsSeats(): void
    {
        [$agadir, , $marrakech] = $this->trip->getOrderedStops();
        $booking = $this->book($agadir, $marrakech, 2);

        self::assertSame(0, $this->trip->getAvailableSeats($agadir, $marrakech));

        $booking->cancel(BookingStatus::CancelledByPassenger, 300, new \DateTimeImmutable('2030-06-01'));

        self::assertSame(2, $this->trip->getAvailableSeats($agadir, $marrakech));
        self::assertSame(0, $this->trip->getBookedSeatsCount());
        self::assertSame(0, $this->trip->getExpectedRevenue());
    }

    public function testATripIsFinishedOnceItsArrivalTimeHasPassedUnlessCancelled(): void
    {
        $before = new \DateTimeImmutable('2030-06-10 12:00');
        $after = new \DateTimeImmutable('2030-06-10 14:00');

        self::assertTrue($this->trip->hasDeparted($before));
        self::assertFalse($this->trip->isFinished($before));
        self::assertTrue($this->trip->isFinished($after));

        $this->trip->cancel(new \DateTimeImmutable('2030-06-09'));

        self::assertFalse($this->trip->isFinished($after));
    }

    public function testDriverCanConfirmDepartureAndArrivalEarly(): void
    {
        $now = new \DateTimeImmutable('2030-06-09 06:00');

        self::assertFalse($this->trip->hasDeparted($now));
        self::assertFalse($this->trip->isFinished($now));

        $this->trip->markStarted($now);
        self::assertTrue($this->trip->hasDeparted($now));
        self::assertFalse($this->trip->isFinished($now));

        $this->trip->markFinished($now);
        self::assertTrue($this->trip->isFinished($now));
    }

    private function book(Stop $from, Stop $to, int $seats): Booking
    {
        $booking = new Booking($this->trip, new User(), $from, $to, $seats, $this->trip->getPrice($from, $to) * $seats);
        $this->trip->getBookings()->add($booking);

        return $booking;
    }
}
