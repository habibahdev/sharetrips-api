<?php

namespace App\Entity\Enum\Status;

/**
 * Statut d'un trajet.
 *
 * - le conducteur peut demander `in_progress` (départ), `cancelled`, puis `completed` (arrivée)
 * - `published` et `full` ne peuvent jamais être demandés par le client : le système les gère
 * - `cancelled` et `completed` sont des états finaux : le trajet n'est plus modifiable
 *
 * Seuls les trajets `published` sont des états finaux : le trajet n'est plus modifiable
 */
enum TripStatus: string
{
    /** Trajet ouvert aux réservations. État initial */
    case PUBLISHED = 'published';

    /** Toutes les places sont réservées : plus de réservation possible tant qu'une annulation n'en libère pas */
    case FULL = 'full';

    /** Trajet démarré : plus de réservation ni de modification des arrêts */
    case IN_PROGRESS = 'in_progress';

    /** Trajet annulé par son conducteur : ses réservations sont annulées en cascade */
    case CANCELLED = 'cancelled';

    /** Trajet effectué : les réservations peuvent être clôturées, payées et évaluées */
    case COMPLETED = 'completed';

    /** Libellé destiné à l'affichage */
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
