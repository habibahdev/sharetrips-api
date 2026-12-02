<?php

namespace App\Entity\Enum\Status;

enum TripStatus: string
{
    case PUBLISHED = 'published';
    case FULL = 'full';
    case IN_PROGRESS = 'in_progress';
    case CANCELLED = 'cancelled';
    case COMPLETED = 'completed';

    public function name(): string
    {
        return match ($this) {
            self::PUBLISHED => 'Publié',
            self::FULL => 'Complet',
            self::IN_PROGRESS => 'En cours',
            self::CANCELLED => 'Annulé',
            self::COMPLETED => 'Terminé'
        };
    }
}
