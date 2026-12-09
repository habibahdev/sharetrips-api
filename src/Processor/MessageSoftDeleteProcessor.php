<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Message;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Supprime un message « en douceur » (soft delete) : la ligne reste en base, marquée comme supprimée.
 *
 * Opération concernée (déclarée dans `Message` via `processor: MessageSoftDeleteProcessor::class`) :
 * - `DELETE /api/messages/{id}` (réservé à l'expéditeur par l'expression `security` de l'opération).
 *
 * Ce processor REMPLACE le processor de suppression par défaut d'API Platform : au lieu de faire un `DELETE` SQL,
 * il renseigne `Message::$deletedAt`. Les messages ainsi marqués disparaissent ensuite des listes et renvoient
 * 404 à la lecture, grâce à `MessageVisibilityExtension` (qui filtre `deletedAt IS NULL`).
 *
 * Intérêt du soft delete : conserver une trace (modération, litiges) tout en masquant le contenu pour les
 * utilisateurs.
 *
 * Il ne retourne rien : API Platform répond alors `204 No Content`. Comme il n'a pas de processor décoré,
 * il n'a pas besoin de `bind` dans `config/services.yaml` (l'autowiring suffit).
 *
 * @implements ProcessorInterface<Message, void>
 */
final readonly class MessageSoftDeleteProcessor implements ProcessorInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param mixed$data
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        if ($data instanceof Message) {
            $data->setDeletedAt(new \DateTimeImmutable());
            $this->entityManager->flush();
        }
    }
}
