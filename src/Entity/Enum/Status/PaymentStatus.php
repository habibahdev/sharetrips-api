<?php

namespace App\Entity\Enum\Status;

/**
 * Statut d'un paiement.
 *
 * - `pending` → `cancelled` : par le passager
 * - `pending` → `succeeded` / `failed` : par le conducteur pour un paiement en espèces, par un admin pour tout
 * - `succeeded` → `refunded` : par un admin
 *
 * `failed`, `cancelled` et `refunded` sont des états finaux. Un paiement `pending` ou `succeeded` est dit "actif"
 * : il bloque la création d'un nouveau paiement pour la même réservation.
 */
enum PaymentStatus: string
{
    /** Paiement créé, pas encore confirmé. État initial. */
    case PENDING = 'pending';

    /** Paiement confirmé : `paidAt` et `confirmedBy` sont renseignés */
    case SUCCEEDED = 'succeeded';

    /** Paiement échoué : le passager peut en créer un nouveau. */
    case FAILED = 'failed';

    /** Paiement annulé avant confirmation : le passager peut en créer un nouveau. */
    case CANCELLED = 'cancelled';

    /** Paiement remboursé (décision d'un admin). */
    case REFUNDED = 'refunded';

    /** Libellé destiné à l'affichage */
    public function name(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::SUCCEEDED => 'Réussi',
            self::FAILED => 'Échec',
            self::CANCELLED => 'Annulé',
            self::REFUNDED => 'Remboursé'
        };
    }
}
