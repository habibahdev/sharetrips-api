<?php

namespace App\Entity\Enum\Type;

enum NotificationType: string
{
    case BOOKING_CONFIRMED = 'Booking confirmed';
    case BOOKING_CANCELLED = 'Booking cancelled';
    case PAYMENT_CONFIRMED = 'Payment confirmed';
    case TRIP_UPDATED = 'Trip updated';
    case TRIP_CANCELLED = 'Trip cancelled';
    case NEW_MESSAGE = 'New message';
    case NEW_REVIEW = 'New review';

    public function name(): string
    {
        return match ($this) {
            self::BOOKING_CONFIRMED => 'Réservation confirmée',
            self::BOOKING_CANCELLED => 'Réservation annulée',
            self::PAYMENT_CONFIRMED => 'Paiement confirmé',
            self::TRIP_UPDATED => 'Trajet modifié',
            self::TRIP_CANCELLED => 'Trajet annulé',
            self::NEW_MESSAGE => 'Nouveau message',
            self::NEW_REVIEW => 'Nouvel avis',
        };
    }
}
