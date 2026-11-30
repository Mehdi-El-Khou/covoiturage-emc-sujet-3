<?php

namespace App\Tests\Domain;

use App\Domain\SeatCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Places libres par segment. Exemple suivi dans tous les tests :
 * Agadir (0) → Essaouira (1) → Marrakech (2) → Casablanca (3), soit 3 segments.
 */
final class SeatCalculatorTest extends TestCase
{
    public function testAnEmptyTripOffersAllItsSeatsOnEverySegment(): void
    {
        self::assertSame([3, 3, 3], SeatCalculator::availablePerSegment(3, 4, []));
    }

    public function testABookingOnlyOccupiesTheSegmentsItTravels(): void
    {
        // Une place d'Essaouira (1) à Marrakech (2) : seul le segment du milieu est touché.
        $occupations = [['from' => 1, 'to' => 2, 'seats' => 1]];

        self::assertSame([0, 1, 0], SeatCalculator::takenPerSegment(4, $occupations));
        self::assertSame([3, 2, 3], SeatCalculator::availablePerSegment(3, 4, $occupations));
    }

    public function testTheSameSeatCanBeSoldOnTwoSuccessivePortions(): void
    {
        // Une seule place : Salma fait Agadir → Essaouira, Youssef Essaouira → Casablanca.
        $occupations = [
            ['from' => 0, 'to' => 1, 'seats' => 1],
            ['from' => 1, 'to' => 3, 'seats' => 1],
        ];

        self::assertSame([1, 1, 1], SeatCalculator::takenPerSegment(4, $occupations));
        self::assertSame([0, 0, 0], SeatCalculator::availablePerSegment(1, 4, $occupations));
    }

    public function testAPortionIsLimitedByItsBusiestSegment(): void
    {
        $occupations = [
            ['from' => 0, 'to' => 2, 'seats' => 2],
            ['from' => 1, 'to' => 3, 'seats' => 1],
        ];

        // Segments : 2 prises, 3 prises, 1 prise → libres avec 4 places : 2, 1, 3.
        self::assertSame([2, 1, 3], SeatCalculator::availablePerSegment(4, 4, $occupations));
        self::assertSame(1, SeatCalculator::available(4, 4, $occupations, 0, 3));
        self::assertSame(2, SeatCalculator::available(4, 4, $occupations, 0, 1));
        self::assertSame(3, SeatCalculator::available(4, 4, $occupations, 2, 3));
    }

    public function testAvailabilityIsNeverNegative(): void
    {
        $occupations = [['from' => 0, 'to' => 1, 'seats' => 5]];

        self::assertSame([0], SeatCalculator::availablePerSegment(3, 2, $occupations));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidPortions(): iterable
    {
        yield 'descente avant la montée' => [2, 1];
        yield 'montée et descente au même endroit' => [1, 1];
        yield 'montée négative' => [-1, 2];
        yield 'descente après le terminus' => [0, 4];
    }

    #[DataProvider('invalidPortions')]
    public function testAnInvalidPortionIsRejected(int $from, int $to): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SeatCalculator::available(3, 4, [], $from, $to);
    }
}
