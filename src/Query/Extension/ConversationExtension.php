<?php

namespace App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Conversation;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restreint la liste des conversations (`GET /api/conversations`) à celles où l'utilisateur participe.
 *
 * Contrairement aux autres extensions, il n'y a pas d'exception pour les admins : une conversation est une
 * correspondance privée entre deux personnes, qu'un administrateur n'a pas à lire. Un admin ne voir donc que ses
 * propres conversations, comme n'importe quel utilisateur.
 *
 * Seules les collections sont filtrées ; l'accès à une conversation précise est contrôlé par l'expression `security`
 * de l'opération (`object.hasParticipant(user)`)
 */
final readonly class ConversationExtension implements QueryCollectionExtensionInterface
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
        if (Conversation::class !== $resourceClass) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }
        $alias = $queryBuilder->getRootAliases()[0];
        $queryBuilder
            ->andWhere(
                sprintf(
                    '(%1$s.passenger = :current_user or %1$s.driver = :current_user)',
                    $alias
                )
            )
            ->setParameter('current_user', $user);
    }
}
