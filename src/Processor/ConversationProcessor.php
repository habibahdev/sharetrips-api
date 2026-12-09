<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Conversation;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles métier de l'ouverture d'une conversation (`Conversation`).
 *
 * Opération concernée (déclarée dans `Conversation` via `processor: ConversationProcessor::class`) :
 * - `POST /api/conversations` : un passager ouvre une conversation avec le conducteur d'un trajet.
 *
 * Règles :
 * - la conversation est TOUJOURS ouverte par un passager : l'utilisateur connecté en devient le `passenger` et le
 *   conducteur du trajet en devient le `driver` (le client n'envoie que le trajet) ;
 * - le conducteur ne peut pas s'écrire à lui-même sur son propre trajet (422) ;
 * - pas de conversation sur un trajet annulé (422) ;
 * - une seule conversation par couple (trajet, passager) (422).
 *
 * Il n'est pas nécessaire d'avoir réservé : un futur passager peut poser des questions avant de réserver.
 *
 * Unicité : la règle est vérifiée par une requête, et doublée par une contrainte d'unicité en base. Si deux
 * requêtes identiques arrivent exactement en même temps, la base refuse la seconde : l'exception est alors
 * convertie en 422, au lieu d'une erreur 500.
 *
 * Câblage (`config/services.yaml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persist_processor`.
 *
 * @implements ProcessorInterface<Conversation, Conversation>
 */
final readonly class ConversationProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $processor
     */
    public function __construct(
        private ProcessorInterface $processor,
        private Security $security,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param mixed $data
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @throws UnprocessableEntityHttpException conducteur du trajet, trajet annulé, ou conversation déjà existante
     */
    public function process(
        mixed $data,
        Operation $operation,
        array $uriVariables = [],
        array $context = []
    ): Conversation {
        $user = $this->security->getUser();
        if (!$data instanceof Conversation || !$user instanceof User) {
            throw new \LogicException('Une conversation et un utilisateur authentifié sont requis.');
        }

        $trip = $data->getTrip();
        if ($trip->getDriver()?->getId() === $user->getId()) {
            throw new UnprocessableEntityHttpException('Vous êtes le conducteur de ce trajet.');
        }
        if (TripStatus::CANCELLED === $trip->getStatus()) {
            throw new UnprocessableEntityHttpException('Ce trajet est annulé.');
        }

        $exists = (int) $this->entityManager->createQuery(
            'SELECT COUNT(c.id)
            FROM ' . Conversation::class . ' c WHERE c.trip = :trip AND c.passenger = :passenger'
        )
            ->setParameter('trip', $trip)
            ->setParameter('passenger', $user)
            ->getSingleScalarResult();
        if ($exists > 0) {
            throw new UnprocessableEntityHttpException('Une conversation existe déjà pour ce trajet.');
        }

        $data->setPassenger($user);
        $data->setDriver($trip->getDriver());

        try {
            return $this->processor->process($data, $operation, $uriVariables, $context);
        } catch (UniqueConstraintViolationException) {
            // Course critique : une requête concurrente vient de créer la même conversation.
            throw new UnprocessableEntityHttpException('Une conversation existe déjà pour ce trajet.');
        }
    }
}
