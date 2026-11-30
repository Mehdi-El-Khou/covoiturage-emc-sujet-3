<?php

namespace App\Enum;

enum BookingStatus: string
{
    case Confirmed = 'confirmed';
    case CancelledByPassenger = 'cancelled_passenger';
    case CancelledByDriver = 'cancelled_driver';

    public function isActive(): bool
    {
        return self::Confirmed === $this;
    }
}
