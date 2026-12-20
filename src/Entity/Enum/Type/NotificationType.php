<?php

namespace App\Entity\Enum\Type;

/**
 * Nature d'une notification : l'événement métier qui l'a déclenchée
 * Les notifications sont créées par le service correspondant.
 */
enum NotificationType: string
{
    /** `booking_confirmed` : à la création d'une réservation, au passager et au conducteur */
    case BOOKING_CONFIRMED = 'booking_confirmed';

    /** `booking_cancelled` : au conducteur, quand un passager annule sa réservation */
    case BOOKING_CANCELLED = 'booking_cancelled';

    /** `payment_confirmed` : au passager et au conducteur, sauf à la personne qui vient de confirmer */
    case PAYMENT_CONFIRMED = 'payment_confirmed';

    /** `payment_confirmed` : au passager et au conducteur, sauf à la personne qui vient de confirmer */
    case PAYMENT_PENDING = 'payment_pending';

    /** `trip_updated` : aux passagers confirmés quand le trajet ou ses arrêts changent */
    case TRIP_UPDATED = 'trip_updated';

    /** `trip_cancelled` : aux passagers dont la réservation vient d'être annulée avec le trajet */
    case TRIP_CANCELLED = 'trip_cancelled';

    /** `new_message` : à l'autre participant d'une conversation (une seule notification non lue par conversation). */
    case NEW_MESSAGE = 'new_message';

    /** `new_review` : au conducteur qui vient de recevoir un avis. */
    case NEW_REVIEW = 'new_review';

    /** Libellé destiné à l'affichage */
    public function name(): string
    {
        return match ($this) {
            self::BOOKING_CONFIRMED => 'Réservation confirmée',
            self::BOOKING_CANCELLED => 'Réservation annulée',
            self::PAYMENT_CONFIRMED => 'Paiement confirmé',
            self::PAYMENT_PENDING => 'Paiement en attente',
            self::TRIP_UPDATED => 'Trajet modifié',
            self::TRIP_CANCELLED => 'Trajet annulé',
            self::NEW_MESSAGE => 'Nouveau message',
            self::NEW_REVIEW => 'Nouvel avis',
        };
    }
}
