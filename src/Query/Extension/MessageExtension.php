<?php

namespace  App\Query\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Message;
use App\Entity\User;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Définit la visibilité des messages : réservés aux participants, et jamais ceux qui sont supprimés.
 *
 * Cette extension implémente deux interfaces :
 * - `QueryCollectionExtensionInterface` : pour les listes (GET /api/messages et GET /api/conversations/{id}/messages).
 * Elle ne garde que les messages non supprimés (`deletedAt IS NULL`) des conversations où l'utilisateur participe.
 * Aucune exception pour les admins : une correspondance privée n'est pas lisible par un administrateur
 *
 * - `QueryItemExtensionInterface` : pour la lecture d'un message précis. Elle ne vérifie que la suppression : un
 * message supprimé renvoie 404, comme s'il n'existait pas. Le droit de lecture (participant()) est contrôlé ensuite
 * par l'expression `security` de l'opération, qui renvoie 403. Distinguer 404 et 403 est un choix délibéré.
 *
 * L'extension d'item s'applique aussi à `DELETE` et `PATCH`, puisqu'ils chargent d'abord le message : on ne peut donc
 * plus supprimer deux fois un message ni modifier un message supprimé.
 */
final readonly class MessageExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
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
        if (Message::class !== $resourceClass) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }
        $alias = $queryBuilder->getRootAliases()[0];
        $conversationAlias = $queryNameGenerator->generateJoinAlias('conversation');
        $queryBuilder
            ->innerJoin(sprintf('%s.conversation', $alias), $conversationAlias)
            ->andWhere(sprintf('%s.deletedAt IS NULL', $alias))
            ->andWhere(
                sprintf(
                    '(%1$s.passenger = :current_user or %1$s.driver = :current_user)',
                    $conversationAlias
                )
            )
            ->setParameter('current_user', $user);
    }

    /**
     * Un message supprimé n'est plus accessible (404).
     * L'accès par participant est vérifié par l'expression de sécurité de l'opération (403).
     *
     * @param QueryBuilder $queryBuilder
     * @param QueryNameGeneratorInterface $queryNameGenerator
     * @param string $resourceClass
     * @param array<string, mixed> $identifiers
     * @param Operation|null $operation
     * @param array<string, mixed> $context
     * @return void
     */
    public function applyToItem(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?Operation $operation = null,
        array $context = []
    ): void {
        if (Message::class !== $resourceClass) {
            return;
        }
        $queryBuilder->andWhere(sprintf('%s.deletedAt IS NULL', $queryBuilder->getRootAliases()[0]));
    }
}
