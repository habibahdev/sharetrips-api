<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Message;
use App\Entity\User;
use App\Service\NotificationService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Règles métier de l'envoi d'un message (`Message`).
 *
 * Opération concernée (déclarée dans `Message` via `processor: MessageProcessor::class`) :
 * - `POST /api/messages`.
 *
 * Règles :
 * - seuls les deux participants d'une conversation peuvent y écrire (403)
 * - l'expéditeur (`sender`) est TOUJOURS l'utilisateur connecté : une valeur envoyée par le client est ignorée
 *   (la propriété n'appartient pas au groupe `message:create`)
 * - la date du dernier message de la conversation (`lastMessageAt`) est mise à jour : elle sert à trier la liste
 *   des conversations de la plus récemment active à la moins récente
 * - le destinataire reçoit un `new_message`, mais UNE SEULE notification non lue par conversation
 *   (voir NotificationManager::newMessage), pour ne pas l'inonder.
 *
 * Les modifications des messages sont gérées ailleurs : marquer comme lu est un simple PATCH (setter
 * `Message::setIsRead`), et la suppression est un « soft delete » (voir MessageSoftDeleteProcessor).
 *
 * Câblage (`config/services.yaml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persist_processor`.
 *
 * @implements ProcessorInterface<Message, Message>
 */
final readonly class MessageProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $processor
     * @param NotificationService $notifications
     * @param Security $security
     */
    public function __construct(
        private ProcessorInterface $processor,
        private Security $security,
        private NotificationService $notifications,
    ) {
    }

    /**
     * @param mixed $data
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @throws AccessDeniedHttpException 403 : l'utilisateur ne participe pas à la conversation
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Message
    {
        $user = $this->security->getUser();
        if (!$data instanceof Message || !$user instanceof User) {
            throw new \LogicException('Un message et un utilisateur authentifié sont requis.');
        }

        // La conversation arrive sous forme d'IRI : API Platform la résout sans contrôler les droits.
        $conversation = $data->getConversation();
        if (!$conversation->hasParticipant($user)) {
            throw new AccessDeniedHttpException('Vous ne participez pas à cette conversation.');
        }

        $data->setSender($user);
        $conversation->setLastMessageAt(new \DateTimeImmutable());
        // L'expéditeur doit être défini avant : la notification en déduit le destinataire.
        $this->notifications->newMessage($data);

        return $this->processor->process($data, $operation, $uriVariables, $context);
    }
}
