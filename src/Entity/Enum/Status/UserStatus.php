<?php

namespace App\Entity\Enum\Status;

enum UserStatus: string
{
    case ACTIVE = 'active';
    case BANNED = 'banned';
    case SUSPENDED = 'suspended';
    case DELETED = 'deleted';
    case DELETION_PENDING = 'deletion_pending';

    public function name(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::BANNED => 'Banni',
            self::SUSPENDED => 'Suspendu',
            self::DELETED => 'Supprimé',
            self::DELETION_PENDING => 'Suppression en attente'
        };
    }
}
