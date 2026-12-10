<?php

namespace App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Payment;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restreint la liste des paiements (`GET /api/payments`) aux personnes concernées.
 * Un utilisateur voit les paiements des réservations dont il est le passager et ceux des réservations de ses trajets
 * (comme conducteur, par exemple pour confirmer un paiement en espèces). Un admin voit tout.
 *
 * Le chemin vers le conducteur est `paiement → réservation → trajet → conducteur` : l'extension ajoute donc deux
 * jointures successives, dont les alias sont fournis par `$queryNameGenerator->generateJoinAlias()` pour éviter toute
 * collision avec les jointures des filtres.
 *
 * Seules les collections sont filtrées ; l'accès à un paiement précis est contrôlé per l'expression `security` de
 * l'opération (passager, conducteur du trajet ou admin)
 */
final readonly class PaymentExtension implements QueryCollectionExtensionInterface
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
        if (Payment::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $bookingAlias = $queryNameGenerator->generateJoinAlias('booking');
        $tripAlias = $queryNameGenerator->generateJoinAlias('trip');

        $queryBuilder
            ->innerJoin(sprintf('%s.booking', $alias), $bookingAlias)
            ->innerJoin(sprintf('%s.trip', $bookingAlias), $tripAlias)
            ->andWhere(
                sprintf(
                    '(%1$s.passenger = :current_user OR %2$s.driver = :current_user)',
                    $bookingAlias,
                    $tripAlias
                )
            )
            ->setParameter('current_user', $user);
    }
}
