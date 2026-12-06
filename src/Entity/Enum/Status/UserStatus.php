<?php

namespace App\Entity\Enum\Status;

/**
 * Statut du cycle de vie d'un compte utilisateur.
 *
 * Il détermine l'accès à l'application : UserChecker refuse la connexion des comptes `banned`, `suspended` et
 * `deleted`, et refuse aussi à chaque requête les jetons JWT de ces comptes. Un compte `deletion_pending` peut encore
 * se connecter
 *
 * Le status n'est modifiable par aucun client via l'API : il est défini à la création ou par un administrateur
 */
enum UserStatus: string
{
    /** Compte normal. État initial */
    case ACTIVE = 'active';

    /** Compte exclu définitivement : connexion refusée */
    case BANNED = 'banned';

    // Compte bloqué temporairement : connexion refusée
    case SUSPENDED = 'suspended';

    /** Compte supprimé : connexion refusée */
    case DELETED = 'deleted';

    /** Suppression demandée mais pas encore effective : la connexion reste possible*/
    case DELETION_PENDING = 'deletion_pending';

    /** Libellé destiné à l'affichage */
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
