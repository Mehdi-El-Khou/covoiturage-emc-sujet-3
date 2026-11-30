<?php

namespace App\Enum;

enum TripStatus: string
{
    case Published = 'published';
    case Cancelled = 'cancelled';
}
