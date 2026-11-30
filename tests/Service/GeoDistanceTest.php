<?php

namespace App\Tests\Service;

use App\Service\GeoDistance;
use PHPUnit\Framework\TestCase;

final class GeoDistanceTest extends TestCase
{
    public function testTheSamePointIsAtDistanceZero(): void
    {
        self::assertEqualsWithDelta(0.0, GeoDistance::straightKm(30.4278, -9.5981, 30.4278, -9.5981), 0.001);
    }

    public function testCasablancaToRabatIsAboutEightySevenKilometresAsTheCrowFlies(): void
    {
        self::assertEqualsWithDelta(87, GeoDistance::straightKm(33.5731, -7.5898, 34.0209, -6.8416), 3);
    }

    public function testTheRoadEstimateIsLongerThanTheStraightLine(): void
    {
        $straight = GeoDistance::straightKm(30.4278, -9.5981, 31.6295, -7.9811);
        $road = GeoDistance::roadKm(30.4278, -9.5981, 31.6295, -7.9811);

        self::assertEqualsWithDelta($straight * GeoDistance::ROAD_FACTOR, $road, 0.001);
        self::assertGreaterThan($straight, $road);
    }

    public function testTheDistanceIsSymmetric(): void
    {
        self::assertEqualsWithDelta(
            GeoDistance::straightKm(30.4278, -9.5981, 34.6814, -1.9086),
            GeoDistance::straightKm(34.6814, -1.9086, 30.4278, -9.5981),
            0.001
        );
    }
}
