<?php

namespace App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restreint la liste des véhicules (`GET /api/vehicles`) à ceux de l'utilisateur connecté.
 *
 * Fonctionnement des extensions : api platform appelle toutes les extensions de collection pour chaque GET de
 * collection, quelle que soit la ressource. Chacune doit donc commencer par vérifier la ressource concernée.
 * Celle-ci ajoute `AND vehicle.owner = :utilisateur` à la requête, avant la pagination et les filtres : le
 * `totalItems` renvoyé reflète donc bien la liste visible.
 *
 * Un admin voit tous les véhicules. Sans utilisateur authentifié (cas théorique : la route exige un jeton), la
 * condition `1 = 0` garantit une liste vide plutôt qu'une fuite de données.
 *
 * Seules les collections sont filtrées ici. L'accès à un véhicule précis (`GET /api/vehicles/{id}`) est contrôlé par
 * l'expression `security` de l'opération (propriétaire ou admin), qui renvoie 403
 *
 * Enregistrée automatiquement du seul fait qu'elle implémente l'interface
 */
final readonly class VehicleExtension implements QueryCollectionExtensionInterface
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
        if (Vehicle::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }
        $user = $this->security->getUser();
        $alias = $queryBuilder->getRootAliases()[0];
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }
        $queryBuilder
            ->andWhere(sprintf('%s.owner = :current_user', $alias))
            ->setParameter('current_user', $user);
    }
}
