<?php

namespace App\Tests\Service;

use App\Service\RegistrationMatch;
use PHPUnit\Framework\TestCase;

final class RegistrationMatchTest extends TestCase
{
    public function testIdenticalPlateAndCardMatch(): void
    {
        self::assertTrue(RegistrationMatch::matches('48213-A-33', '48213-A-33'));
        self::assertTrue(RegistrationMatch::matches('48213 A 33', '48213-A-33'));
    }

    public function testCardContainingThePlateMatches(): void
    {
        self::assertTrue(RegistrationMatch::matches('48213-A-33', 'MA48213A33'));
    }

    public function testDifferentNumbersAreRejected(): void
    {
        self::assertFalse(RegistrationMatch::matches('48213-A-33', '99999-B-01'));
        self::assertFalse(RegistrationMatch::matches('48213-A-33', ''));
    }
}
