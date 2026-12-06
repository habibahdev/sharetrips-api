<?php

namespace App\Entity\Enum\Type;

/**
 * Catégorie d'un véhicule autorisé à effectuer des trajets.
 * Le type est informatif : la capacité réelle est portée par `Vehicle::$seats`
 */
enum VehicleType: string
{
    /** Voiture particulière */
    case CAR = 'Car';

    /** Monospace de grande capacité */
    case VAN = 'Van';

    /** Libellé destiné à l'affichage */
    public function name(): string
    {
        return match ($this) {
            self::CAR => 'Voiture',
            self::VAN => 'Van',
        };
    }
}
