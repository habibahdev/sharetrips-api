<?php

namespace App\Entity\Enum\Method;

enum PaymentMethod: string
{
    case CARD = 'card';
    case CASH = 'cash';

    public function name(): string
    {
        return match ($this) {
            self::CARD => 'Carte',
            self::CASH => 'Espèces'
        };
    }
}
