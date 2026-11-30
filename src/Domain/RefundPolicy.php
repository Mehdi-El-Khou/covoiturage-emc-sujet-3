<?php

namespace App\Domain;

/**
 * Règles de remboursement (paiement simulé).
 *
 * Passager qui annule, selon le délai avant l'heure de sa montée :
 *   - 24 h ou plus     → 100 %
 *   - entre 2 h et 24 h → 50 %
 *   - moins de 2 h      → 0 %
 *
 * Conducteur qui annule : les passagers sont toujours remboursés à 100 %.
 */
final class RefundPolicy
{
    public const FULL_REFUND_HOURS = 24;
    public const PARTIAL_REFUND_HOURS = 2;
    public const PARTIAL_REFUND_PERCENT = 50;

    public static function passengerRefundPercent(\DateTimeImmutable $boardingAt, \DateTimeImmutable $now): int
    {
        $secondsLeft = $boardingAt->getTimestamp() - $now->getTimestamp();

        if ($secondsLeft >= self::FULL_REFUND_HOURS * 3600) {
            return 100;
        }

        if ($secondsLeft >= self::PARTIAL_REFUND_HOURS * 3600) {
            return self::PARTIAL_REFUND_PERCENT;
        }

        return 0;
    }

    public static function passengerRefundAmount(int $totalPrice, \DateTimeImmutable $boardingAt, \DateTimeImmutable $now): int
    {
        return intdiv($totalPrice * self::passengerRefundPercent($boardingAt, $now), 100);
    }

    public static function driverCancellationRefundAmount(int $totalPrice): int
    {
        return $totalPrice;
    }
}
