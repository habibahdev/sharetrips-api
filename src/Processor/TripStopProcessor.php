<?php

namespace App\Processor;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles métier de la gestion des arrêts d'un trajet, sous ressource de Trip
 *
 * Opérations concernées :
 * - `POST /api/trips/{tripId}/stops` : ajouter un arrêt
 * - `PATCH /api/trips/{tripId}/stops/{id}` : modifier un arrêt
 * - `DELETE /api/trips/{tripId}/stops/{id}` : supprimer un arrêt
 *
 * Règles :
 * – seul le conducteur du trajet (ou un admin) peut agir ; pour patch et delete c'est l'expression `security` de
 * l'opération qui le vérifie, pour post, c'est ce processor (le trajet n'est pas encore rattaché à l'arrêt au moment où
 * la sécurité est évaluée)
 * – les arrêts ne sont modifiables que tant que le trajet est `published` ou `full`
 * – un trajet compte au plus {@see self::MAX_STOPS} arrêts
 * – l'heure d'arrivée estimée d'un arrêt doit se situer entre le départ et l'heure d'arrivée du trajet
 * – sans `position` à la création, l'arrêt est aouté en fin de liste
 * – les positions peuvent se répéter (utile pour échanger deux arrêts en deux requêtes) ; à égalité, l'ordre est
 * départagé par l'identifiant
 * – chaque modification prévient les passagers confirmés
 *
 * Particulartié techniques :
 * – ce processor reçoit deux processors décorés : celui de persistance (post, pacth) et celui de suppression (delete)
 * – pour delete, il retourne `null`
 * – pour post, le trajet parent est retrouvé avec `uriVariables['tripId']`
 *
 * Câblage (`config/services.yml`) : `$persistProcessor` reçoit `api_platform.doctrine.orm.state.persit_processor`
 * et `$removeProcessor` reçoit `api_platform.doctrine.orm.state.remove_processor`
 *
 * @implements ProcessorInterface<TripStop, TripStop|null>
 */
final readonly class TripStopProcessor implements ProcessorInterface
{
    /** @var int Nombre d'arrêts intermédiaires par trajet. */
    private const int MAX_STOPS = 10;

    /**
     * @param ProcessorInterface<mixed, mixed> $persistProcessor
     * @param ProcessorInterface<mixed, mixed> $removeProcessor
     * @param Security $security
     * @param EntityManagerInterface $entityManager
     * @param NotificationService $notifications
     */
    public function __construct(
        private ProcessorInterface $persistProcessor,
        private ProcessorInterface $removeProcessor,
        private Security $security,
        private EntityManagerInterface $entityManager,
        private NotificationService $notifications
    ) {
    }

    /**
     * @param mixed $data
     * @param Operation $operation
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     * @return TripStop|null
     * @throws NotFoundHttpException trajet inexistant
     * @throws AccessDeniedHttpException l'utilisateur n'est pas le conducteur
     * @throws UnprocessableEntityHttpException trajet clos, limite d'arrêts atteinte, heure hors créneau
     * @throws \Throwable
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?TripStop
    {
        $user = $this->security->getUser();
        if (!$data instanceof TripStop || !$user instanceof User) {
            throw new \LogicException('Un arrêt et un utilisateur authentifié sont requis');
        }

        if ($operation instanceof DeleteOperationInterface) {
            $trip = $data->getTrip();
            $this->assertEditable($trip);
            $this->notifications->updatedTrip($trip);
            $this->removeProcessor->process($data, $operation, $uriVariables, $context);
            return null;
        }
        if ($operation instanceof Post) {
            $trip = $this->entityManager->find(Trip::class, $uriVariables['tripId'] ?? 0)
                ?? throw new NotFoundHttpException('Trajet introuvable.');

            if ($trip->getDriver()?->getId() !== $user->getId() && !$this->security->isGranted('ROLE_ADMIN')) {
                throw new AccessDeniedHttpException('Seul le conducteur peut modifier les arrêts de ce trajet.');
            }
            $this->assertEditable($trip);

            if ($trip->getTripStops()->count() >= self::MAX_STOPS) {
                throw new UnprocessableEntityHttpException(
                    sprintf('Un trajet ne peut pas avoir plus de %d arrêts.', self::MAX_STOPS)
                );
            }

            $trip->addTripStop($data);
            // Sans position fournie, l'arrêt est ajouté après le dernier.
            if (null === $data->getPosition()) {
                $max = (int) $this->entityManager->createQuery(
                    'select coalesce(max(s.position), 0) from ' . TripStop::class . ' s where s.trip = :trip'
                )
                    ->setParameter('trip', $trip)
                    ->getSingleScalarResult();
                $data->setPosition($max + 1);
            }

            $this->assertEtaWithinTrip($trip, $data);
            $this->notifications->updatedTrip($trip);
        } else {
            // PATCH : le droit d'agir a déjà été vérifié par l'expression `security` de l'opération.
            $trip = $data->getTrip();
            $this->assertEditable($trip);
            $this->assertEtaWithinTrip($trip, $data);

            if ($this->hasChanged($data)) {
                $this->notifications->updatedTrip($trip);
            }
        }
        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }

    /**
     * Les arrêts ne sont modifiables que tant que le trajet est publié ou complet
     *
     * @param Trip $trip
     * @return void
     * @throws UnprocessableEntityHttpException si le trajet est en cours, terminé ou annulé
     */
    private function assertEditable(Trip $trip): void
    {
        if (!\in_array($trip->getStatus(), [TripStatus::PUBLISHED, TripStatus::FULL], true)) {
            throw new UnprocessableEntityHttpException(
                'Les arrêts ne sont modifiables que tant que le trajet est publié ou complet.'
            );
        }
    }

    /**
     * L'heure d'arrivée estimée d'un trajet (si elle est fournie) doit être comprise entre le départ du trajet et son
     * arrivée estimée (si elle est connue).
     *
     * @param Trip $trip
     * @param TripStop $stop
     * @return void
     * @throws UnprocessableEntityHttpException si l'heure sort de ce créneau
     */
    private function assertEtaWithinTrip(Trip $trip, TripStop $stop): void
    {
        $eta = $stop->getEstimatedArrivalAt();
        if (null === $eta) {
            return;
        }

        $tripEta = $trip->getEstimatedArrivalAt();
        if ($eta < $trip->getDepartureAt() || (null !== $tripEta && $eta > $tripEta)) {
            throw new UnprocessableEntityHttpException(
                "L'heure d'arrivée estimée doit être comprise entre le départ et l'arrivée du trajet."
            );
        }
    }

    /**
     * Indique si le patch a réellement modifié l'arrêt (adresse, position ou heure d'arrivée estimée), en comparant
     * l'état courant à l'état d'origine conservé par doctrine. Évite de notifier pour une requête sans effet
     *
     * @param TripStop $stop
     * @return bool
     */
    private function hasChanged(TripStop $stop): bool
    {
        $original = $this->entityManager->getUnitOfWork()->getOriginalEntityData($stop);

        return ($original['address'] ?? null) !== $stop->getAddress()
            || ($original['position'] ?? null) !== $stop->getPosition()
            || ($original['estimatedArrivalAt'] ?? null) != $stop->getEstimatedArrivalAt();
    }
}
