<?php

namespace App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Booking;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restreint la liste des réservations (`GET /api/bookings`) aux personnes concernées.
 * Un utilisateur voit les réservations qu'il a faites (comme passager) et celles des trajets qu'il conduit
 * (comme conducteur). Un admin voit tout.
 *
 * Le critère "conducteur" nécessite de remonter jusqu'au trajet : l'extension ajoute donc une jointure
 * (`INNER JOIN booking.trip`). Son alias est demandé à `$queryNameGenerator->generateJoinAlias()`, qui garantit un nom
 * unique : sans cela, une jointure ajoutée par un filtre api platform pourrait entrer en collision avec elle.
 *
 * Seules les collections sont filtrées ; l'accès à une réservation précise est contrôlé par l'expression `security`
 * de l'opération (passager, conducteur du trajet ou admin)
 */
final readonly class BookingExtension implements QueryCollectionExtensionInterface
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
        if (Booking::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $tripAlias = $queryNameGenerator->generateJoinAlias('trip');

        $queryBuilder
            ->innerJoin(sprintf('%s.trip', $alias), $tripAlias)
            ->andWhere(
                sprintf(
                    '(%1$s.passenger = :current_user OR %2$s.driver = :current_user)',
                    $alias,
                    $tripAlias
                )
            )
            ->setParameter('current_user', $user);
    }
}
