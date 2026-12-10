<?php

namespace App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Détermine quels trajets apparaissent dans `GET /api/trips`
 *
 * Règle : un utilisateur voit les trajets `published` ou `full` (ceux qu'on peut chercher et réserver) et tous les
 * siens, quel que soit leur statut (en cours, terminé, annulé). Un admin voit tout.
 * Sans cette règle, n'importe qui verrait les trajets annulés ou terminés des autres.
 *
 * Traduction sql : `(trip.status IN ('published', 'full') OR trip.driver = :utilisateur)`. Les status sont passés sous
 * forme de valeurs textuelles (`->value`) car la colonne est une chaîne en base.
 *
 * Seules les collections sont filtrées : `GET /api/trips/{id}` reste accessibles à tout utilisateur connecté. C'est
 * volontaire un trajet pouvant être référencé ailleurs (réservation, conversation) même s'il n'est plus listé.
 *
 */
final readonly class TripExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private Security $security)
    {
    }

    /**
     * @param QueryBuilder $queryBuilder
     * @param QueryNameGeneratorInterface $queryNameGenerator
     * @param string $resourceClass
     * @param Operation|null $operation
     * @param array<string, mixed> $context
     * @return void
     */
    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        if (Trip::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }
        $user = $this->security->getUser();
        $alias = $queryBuilder->getRootAliases()[0];
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }
        $queryBuilder
            ->andWhere(sprintf('(%1$s.status in (:visible_statuses) or %1$s.driver = :current_driver)', $alias))
            ->setParameter('visible_statuses', [TripStatus::PUBLISHED->value, TripStatus::FULL->value])
            ->setParameter('current_driver', $user);
    }
}
