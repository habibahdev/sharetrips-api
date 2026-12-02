<?php

namespace App\Entity\Enum\Status;

enum BookingStatus: string
{
    case CONFIRMED = 'Confirmed';
    case CANCELLED = 'Cancelled';
    case COMPLETED = 'Completed';
    case NO_SHOW = 'No show';

    public function name(): string
    {
        return match ($this) {
            self::CONFIRMED => 'Confirmé',
            self::CANCELLED => 'Annulée',
            self::COMPLETED => 'Terminée',
            self::NO_SHOW => 'Absent'
        };
    }
}
