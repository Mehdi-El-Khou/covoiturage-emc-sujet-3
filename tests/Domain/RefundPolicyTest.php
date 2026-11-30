<?php

namespace App\Tests\Domain;

use App\Domain\RefundPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RefundPolicyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function delays(): iterable
    {
        // délai entre l'annulation et l'heure de montée, pourcentage remboursé
        yield '3 jours avant' => ['-3 days', 100];
        yield '24 h pile avant' => ['-24 hours', 100];
        yield '23 h 59 avant' => ['-23 hours -59 minutes', 50];
        yield '5 h avant' => ['-5 hours', 50];
        yield '2 h pile avant' => ['-2 hours', 50];
        yield '1 h 59 avant' => ['-1 hour -59 minutes', 0];
        yield '10 minutes avant' => ['-10 minutes', 0];
    }

    #[DataProvider('delays')]
    public function testPassengerRefundDependsOnTheDelayBeforeBoarding(string $delay, int $expectedPercent): void
    {
        $boardingAt = new \DateTimeImmutable('2030-06-10 08:00:00');
        $now = $boardingAt->modify($delay);

        self::assertSame($expectedPercent, RefundPolicy::passengerRefundPercent($boardingAt, $now));
    }

    public function testRefundAmountIsRoundedDownToWholeDirhams(): void
    {
        $boardingAt = new \DateTimeImmutable('2030-06-10 08:00:00');

        self::assertSame(150, RefundPolicy::passengerRefundAmount(150, $boardingAt, $boardingAt->modify('-2 days')));
        self::assertSame(37, RefundPolicy::passengerRefundAmount(75, $boardingAt, $boardingAt->modify('-5 hours')));
        self::assertSame(0, RefundPolicy::passengerRefundAmount(150, $boardingAt, $boardingAt->modify('-1 hour')));
    }

    public function testADriverCancellationAlwaysRefundsEverything(): void
    {
        self::assertSame(150, RefundPolicy::driverCancellationRefundAmount(150));
    }
}
