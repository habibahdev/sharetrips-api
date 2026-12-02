<?php

namespace App\Entity\Enum\Type;

enum VehicleType: string
{
    case CAR = 'Car';
    case VAN = 'Van';

    public function name(): string
    {
        return match ($this) {
            self::CAR => 'Voiture',
            self::VAN => 'Van',
        };
    }
}
