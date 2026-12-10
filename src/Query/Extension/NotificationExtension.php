<?php

namespace App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Notification;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restreint la liste des notifications (`GET /api/notifications`) à celles du destinataire connecté.
 *
 * Aucune exception pour les admins : une notification est personnelles, chacun ne voit que les siennes. C'est aussi
 * pourquoi la propriété `recipient` n'est pas exposée dans l'api : elle serait toujours égale à l'utilisateur connecté.
 *
 * Seules les collections sont filtrées ; l'accès à une notification précise (lecture, marquage comme lue, suppression)
 * est contrôlé par l'expression `security` des opérations (`object.getRecipient() == user`)
 */
final readonly class NotificationExtension implements QueryCollectionExtensionInterface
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
        if (Notification::class !== $resourceClass) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $queryBuilder
            ->andWhere(sprintf('%s.recipient = :current_user', $alias))
            ->setParameter('current_user', $user);
    }
}
