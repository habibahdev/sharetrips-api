<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles métier des écritures sur un trajet.
 *
 * Opérations concernées :
 * - `POST /api/trips` : création
 * - `PATCH /api/trips/{id}` : modification (y compris les changements de statut)
 *
 * Il n'y a pas de DELETE : un trajet ne se supprime pas ; il s'annule
 *
 * CRÉATION
 * – le conducteur est toujours l'utilisateur connecté, jamais une valeur saisie par le client
 * – le véhicule doit lui appartenir, être actif et avoir assez de places
 * – deux arrêts ne peuvent pas partager la même position
 * – le statut initial est forcé à - `PATCH /api/trips/{id}` même si le client en envoi un autre
 *
 * MODIFICATION :
 * – un trajet `cancelled` ou `completed` est clos : plus aucune modification
 * – les changements de statut suivent la table {@see self::TRANSITIONS} ; le client ne peut pas demander `full` qui
 * découle des réservations
 * – on en peut pas proposer moins de places que le nombre déjà réservé
 * – annuler le trajet annule en cascade ses réservations confirmées et prévient les passagers
 * – modifier un champ qui ontéresse les passager (lieux, horaires, prix) les prévient aussi
 *
 * Articulation avec la validation : les contraintes déclarées sur l'entité (`Assert\...`) sont évaluées avant ce
 * processor. Ici ne restent que les règles qui dépendent de l'utilisateur connecté ou de l'état en base
 *
 * Câblage (`config/services.yml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persit_processor`
 *
 * @implements ProcessorInterface<Trip, Trip>
 */
final readonly class TripProcessor implements ProcessorInterface
{
    /**
     * Transitions de statut que le conducteur peut demander, indexées par le statut d'origine
     *
     * - `published` ou `full` -> `in_progress` (départ) ou `cancelled`
     * - `in_progress` → `completed` (arrivée)
     *
     * `cancelled` et `completed` sont des états finaux, donc absents de la table, `published` et `full` ne sont
     * jamais des cibles : ils sont gérés par le système
     *
     * @var array<string, list<TripStatus>>
     */
    private const TRANSITIONS = [
        'published' => [TripStatus::IN_PROGRESS, TripStatus::CANCELLED],
        'full' => [TripStatus::IN_PROGRESS, TripStatus::CANCELLED],
        'in_progress' => [TripStatus::COMPLETED],
    ];

    /**
     * @param Security $security utilisateur authentifié
     * @param ProcessorInterface<mixed, mixed> $processor processor de persistance doctrine
     * @param EntityManagerInterface $entityManager
     * @param NotificationService $notification
     */
    public function __construct(
        private Security $security,
        private ProcessorInterface $processor,
        private EntityManagerInterface $entityManager,
        private NotificationService $notification,
    ) {
    }

    /**
     * Applique les règles métier de création ou de modification, puis délègue l'enregistrement.
     *
     * @param mixed $data le trajet : désérialisé et validé (post) ou chargé puis modifié (patch)
     * @param Operation $operation
     * @param array<string, mixed> $uriVariables variables de l'url
     * @param array<string, mixed> $context contexte api platform transmis tel quel au processor décoré
     * @return Trip
     * @throws \Throwable
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Trip
    {
        if ($data instanceof Trip) {
            if ($operation instanceof Post) {
                $this->prepareCreation($data);
            } else {
                $this->checkUpdate($data);
            }
        }

        return $this->processor->process($data, $operation, $uriVariables, $context);
    }

    /**
     * Vérifie et complète un trajet qui vient d'être créé.
     * Le conducteur et le statut sont posés ici, côté serveur, car aucun des deux n'est modifiable par le client.
     *
     * @param Trip $trip
     * @return void
     * @throws \LogicException si aucun utilisateur n'est authentifié
     * @throws AccessDeniedHttpException si le véhicule n'appartient pas à l'utilisateur
     * @throws UnprocessableEntityHttpException si le véhicule est inactif, trop petit, ou si des positions d'arrêts se
     * répètent
     */
    private function prepareCreation(Trip $trip): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Un utilisateur authentifié est requis');
        }
        $vehicle = $trip->getVehicle();
        if ($vehicle->getOwner()?->getId() !== $user->getId()) {
            throw new AccessDeniedHttpException('Ce véhicule ne vous appartient pas');
        }
        if (!$vehicle->isActive()) {
            throw new UnprocessableEntityHttpException('Ce véhicule est désactivé');
        }
        $this->assertSeatsFitVehicle($trip);
        $this->assertStopPositionsUnique($trip);
        $trip->setDriver($user);
        $trip->setStatus(TripStatus::PUBLISHED);
    }

    /**
     * Vérifie une modification de trajet : trajet encore ouvert, transition de statut valide, places cohérentes.
     * Déclenche aussi l'annulation en cascade des réservations et les notifications aux passagers.
     * Lors d'un patch, api platform applique les modifications directement sur l'entité gérée par doctrine : quand ce
     * code s'exécute, `$trip->getStatus()` contient déjà la nouvelle valeur. L'état d'origine reste disponible dans
     * l'UnitOfWork
     *
     * @param Trip $trip
     * @return void
     * @throws \LogicException si le statut d'origine est introuvable
     * @throws UnprocessableEntityHttpException trajet clos, trnasition interdite ou places insuffisantes
     */
    private function checkUpdate(Trip $trip): void
    {
        $original = $this->entityManager->getUnitOfWork()->getOriginalEntityData($trip);
        $before = $original['status'] ?? null;
        if (\is_string($before)) {
            $before = TripStatus::from($before);
        }
        if (!$before instanceof TripStatus) {
            throw new \LogicException("Impossible de déterminer le statut d'origine du trajet");
        }
        if (\in_array($before, [TripStatus::CANCELLED, TripStatus::COMPLETED], true)) {
            throw new UnprocessableEntityHttpException('Ce trajet est clos et ne peut plus être modifié');
        }
        $after = $trip->getStatus();
        if ($after !== $before && !\in_array($after, self::TRANSITIONS[$before->value] ?? [], true)) {
            throw new UnprocessableEntityHttpException(
                sprintf(
                    'Changement de statut impossible : %s → %s',
                    $before->value,
                    $after->value
                )
            );
        }

        $cancelledPassengers = [];
        if (TripStatus::CANCELLED === $after) {
            foreach ($trip->getBookings() as $booking) {
                if (BookingStatus::CONFIRMED === $booking->getStatus()) {
                    $booking->setStatus(BookingStatus::CANCELLED);
                    $cancelledPassengers[] = $booking->getPassenger();
                }
            }
        }
        if ($trip->getSeatsOffered() < $trip->getSeatsBooked()) {
            throw new UnprocessableEntityHttpException(
                'Des places sont déjà réservées : vous ne pouvez pas en proposer moins.'
            );
        }
        $this->assertSeatsFitVehicle($trip);
        if (TripStatus::CANCELLED === $after) {
            $this->notification->cancelledTrip($trip, $cancelledPassengers);
        } elseif ($this->hasTrackedChanges($trip, $original)) {
            $this->notification->updatedTrip($trip);
        }
    }

    /**
     * Vérifie que le nombre de places proposées ne dépasse pas la capacité du véhicule.
     *
     * @param Trip $trip
     * @return void
     * @throws UnprocessableEntityHttpException si le trajet propose plus de places que le véhicule n'en a
     */
    private function assertSeatsFitVehicle(Trip $trip): void
    {
        $capacity = $trip->getVehicle()?->getSeats();
        if (null !== $capacity && $trip->getSeatsOffered() > $capacity) {
            throw new UnprocessableEntityHttpException(
                sprintf('Ce véhicule ne propose que %d place(s).', $capacity)
            );
        }
    }

    /**
     * Vérifie que deux arrêts envoyés à la création n'ont pas la même position.
     *
     * @param Trip $trip
     * @return void
     * @throws UnprocessableEntityHttpException si une position apparaît plusieurs fois
     */
    private function assertStopPositionsUnique(Trip $trip): void
    {
        $positions = $trip->getTripStops()->map(static fn ($stop) => $stop->getPosition())->toArray();
        if (\count($positions) !== \count(array_unique($positions))) {
            throw new UnprocessableEntityHttpException('Deux arrêts ne peuvent pas avoir la même position.');
        }
    }

    /**
     * Indique si un champ qui intéresse les passagers a changé : lieux, horaires de départ et d'arrivée, prix.
     * Un changement de statut seul (`in_progress`, `completed`) ou du nombre de places ne déclenche donc pas de
     * notification "Trajet modifié".
     *
     * @param Trip $trip
     * @param array<string, mixed> $original
     * @return bool
     */
    private function hasTrackedChanges(Trip $trip, array $original): bool
    {
        $current = [
            'departure' => $trip->getDeparture(),
            'destination' => $trip->getDestination(),
            'departureAt' => $trip->getDepartureAt(),
            'estimatedArrivalAt' => $trip->getEstimatedArrivalAt(),
            'pricePerSeat' => $trip->getPricePerSeat(),
        ];

        foreach ($current as $field => $value) {
            if (($original[$field] ?? null) != $value) {
                return true;
            }
        }
        return false;
    }
}
