<?php

namespace App\Entity\Enum\Status;

/**
 * Statut d'une réservation.
 *
 * Seules les réservations `confirmed` et `completed` occupent des places du trajet
 * `cancelled`, `completed` et `no_show` sont des états finaux
 */
enum BookingStatus: string
{
    /** Réservation active : le passager a ses places. État initial */
    case CONFIRMED = 'confirmed';

    /** Réservation annulée : les places sont libérées */
    case CANCELLED = 'cancelled';

    /** Trajet effectué : la réservation peut être payée et le passager peut déposer un avis sur le conducteur */
    case COMPLETED = 'completed';

    /** Le passager ne s'est pas présenté : les places sont libérées, aucun avis n'est possible */
    case NO_SHOW = 'no_show';

    /** Libellé destiné à l'affichage */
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
