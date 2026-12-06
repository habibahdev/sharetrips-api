<?php

namespace App\Entity\Enum\Method;

/**
 * Mode de règlement d'un paiement.
 * Le mode détermine qui confirme le paiement :
 * - `cash` : le conducteur confirme avoir reçu les espèces
 * - `card` : en attendant l'intégration d'un prestataire seul admin peut confirmer
 */
enum PaymentMethod: string
{
    /** Carte bancaire (confirmation provisoire de l'admin) */
    case CARD = 'card';

    /** Espèces remises au conducteur */
    case CASH = 'cash';

    /** Libellé destiné à l'affichage */
    public function name(): string
    {
        return match ($this) {
            self::CARD => 'Carte',
            self::CASH => 'Espèces'
        };
    }
}
