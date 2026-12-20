<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Booking;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trip;
use App\Entity\User;
use App\Service\NotificationService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles métier des écritures sur une réservation.
 *
 * Opérations concernées (déclarées dans `Booking` via `processor: BookingProcessor::class`) :
 * - `POST /api/bookings` : réserver des places
 * - `PATCH /api/bookings/{id}` : changer le statu (seul `status` est modifiable)
 *
 * Il n'y a pas de `DELETE` : une réservation s'annule (statut `cancelled`)
 *
 * CRÉATION :
 * – le passager est 'utilisateur connecté et le statut initial est `confirmed`
 * – le prix par place est copié depuis le trajet au moment de la réservation (le total est calculé par l'entité) :
 * modifier ensuite le prix du trajet ne change pas les réservations existantes
 * – refusé : réserver son propre trajet, un trajet complet, annulé, en cours ou déjà parti
 * – une seule réservation `confirmed` par passager et par trajet
 * – le nombre de places demandé ne doit pas dépasser les places restantes
 * – si la réservation prend la dernière place, le trajet passe à `full`
 *
 * MODIFICATION DE STATUT :
 * | Transition | Qui peut la demander | Condition |
 *  |------------------------|-----------------------------|----------------------------------------|
 *  | confirmed → cancelled | le passager (ou un admin) | trajet published/full et pas encore parti |
 *  | confirmed → completed | le conducteur (ou un admin) | trajet in_progress ou completed |
 *  | confirmed → no_show | le conducteur (ou un admin) | trajet in_progress ou completed |
 *
 * Toute autre transition est refusée ; une réservation déjà clôturée n'évolue plus. Annule une réservation sur un
 * trajet `full` repasse le trajet à `published`, puisqu'une place se libère
 *
 * CONCURRENCE : tout le traitement s'exécute dans une transaction qui verrouille la ligne du trajet
 * (`SELECT ... FOR UPDATE`). Deux passagers qui réservent la dernière place en même temps sont ainsi traités l'un après
 * l'autre : le second voit les places déjà prises et reçoit une erreur, au lieu de provoquer un surbooking
 *
 * NOTIFICATIONS : confirmées au passager et au conducteur à la création ; le conducteur est prévenu d'une annulation
 * Elles sont créées après l'enregistrement, car elles référencent l'identifiant de la réservation, qui n'existe
 * qu'après le flush de la persistance ; D'où un second `flush()` en fin de transaction
 *
 * Câblage (`config/services.yml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persit_processor`
 *
 * @implements ProcessorInterface<Booking, Booking>
 *
 */
final readonly class BookingProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $processor
     * @param Security $security
     * @param EntityManagerInterface $entityManager
     * @param NotificationService $notifications
     */
    public function __construct(
        private ProcessorInterface $processor,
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
     * @return Booking
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Booking
    {
        $user = $this->security->getUser();
        if (!$data instanceof Booking || !$user instanceof User) {
            throw new \LogicException('Une réservation et un utilisateur authentifié sont requis');
        }

        return $this->entityManager->wrapInTransaction(
            function () use ($data, $operation, $user, $uriVariables, $context): Booking {
                $trip = $data->getTrip();
                $this->entityManager->lock($trip, LockMode::PESSIMISTIC_WRITE);
                $cancelled = false;
                if ($operation instanceof Post) {
                    $this->prepareCreation($data, $trip, $user);
                } else {
                    $cancelled = $this->prepareUpdate($data, $trip, $user);
                }
                $booking = $this->processor->process($data, $operation, $uriVariables, $context);
                if ($operation instanceof Post) {
                    $this->notifications->createdBooking($booking);
                } else {
                    $this->notifications->cancelledBooking($booking);
                }
                $this->entityManager->flush();
                return $booking;
            }
        );
    }

    /**
     * Contrôle une nouvelle réservation et la complète (passager, prix, statut).
     * Passe le trajet à `full` si elle prend les dernières places
     * @param Booking $booking
     * @param Trip $trip
     * @param User $user
     * @return void
     * @throws UnprocessableEntityHttpException trajet indosponible, doublon, ou pas assez de places
     */
    private function prepareCreation(Booking $booking, Trip $trip, User $user): void
    {
        if ($trip->getDriver()?->getId() === $user->getId()) {
            throw new UnprocessableEntityHttpException('Vous ne pouvez pas réserver votre propre trajet');
        }
        if (TripStatus::FULL === $trip->getStatus()) {
            throw new UnprocessableEntityHttpException("Ce trajet est complet");
        }
        if (TripStatus::PUBLISHED !== $trip->getStatus() || $trip->getDepartureAt() <= new \DateTimeImmutable()) {
            throw new UnprocessableEntityHttpException("Ce trajet n'accepte plus de réservation");
        }
        $alreadyBooked = (int) $this->entityManager->createQuery(
            'select count(b.id) from ' . Booking::class . ' b
            where b.trip = :trip and b.passenger = :passenger and b.status = :status'
        )
            ->setParameter('trip', $trip)
            ->setParameter('passenger', $user)
            ->setParameter('status', BookingStatus::CONFIRMED->value)
            ->getSingleScalarResult();
        if ($alreadyBooked > 0) {
            throw new UnprocessableEntityHttpException('Vous avez déjà une réservation sur ce trajet');
        }
        $remaining = (int) $trip->getSeatsOffered() - $this->countSeatsTaken($trip);
        if ($booking->getSeatsBooked() > $remaining) {
            throw new UnprocessableEntityHttpException(
                sprintf(
                    'Il ne reste que %d place(s) sur ce trajet',
                    max(
                        0,
                        $remaining
                    )
                )
            );
        }
        $booking->setPassenger($user);
        $booking->setPricePerSeat((string) $trip->getPricePerSeat());
        $booking->setStatus(BookingStatus::CONFIRMED);
        if ($booking->getSeatsBooked() === $remaining) {
            $trip->setStatus(TripStatus::FULL);
        }
    }

    /**
     * Contrôle un changement de statut de réservation. Libère le trajet (`full` → `published`) en cas d'annulation.
     * Le statut d'origine est lu dans l'UnitOfWork : lors d'un patch, l'entité contient déjà le nouveau statut
     * @param Booking $booking
     * @param Trip $trip
     * @param User $user
     * @return bool true si la réservation vient d'être annulée, false sinon
     * @throws \LogicException si le trajet d'origine est introuvable
     * @throws AccessDeniedHttpException l'utilisateur n'a pas le rôle requis pour cette transition
     * @throws UnprocessableEntityHttpException réservation close, trajet dans un état incompatible, transition incoonue
     */
    private function prepareUpdate(Booking $booking, Trip $trip, User $user): bool
    {
        $original = $this->entityManager->getUnitOfWork()->getOriginalEntityData($booking);
        $before = $original['status'] ?? null;
        if (\is_string($before)) {
            $before = BookingStatus::from($before);
        }
        if (!$before instanceof BookingStatus) {
            throw new \LogicException("Impossible de déterminer le statut d'origine de la réservation.");
        }

        $after = $booking->getStatus();
        if ($after === $before) {
            return false;
        }
        if (BookingStatus::CONFIRMED !== $before) {
            throw new UnprocessableEntityHttpException(
                'Cette réservation est clôturée et ne peut plus changer de statut.'
            );
        }

        $isAdmin = $this->security->isGranted('ROLE_ADMIN');
        $isPassenger = $booking->getPassenger()?->getId() === $user->getId();
        $isDriver = $trip->getDriver()?->getId() === $user->getId();

        if (BookingStatus::CANCELLED === $after) {
            if (!$isPassenger && !$isAdmin) {
                throw new AccessDeniedHttpException('Seul le passager peut annuler sa réservation.');
            }
            if (
                !\in_array($trip->getStatus(), [TripStatus::PUBLISHED, TripStatus::FULL], true)
                || $trip->getDepartureAt() <= new \DateTimeImmutable()
            ) {
                throw new UnprocessableEntityHttpException(
                    'Le trajet est déjà parti ou clos : annulation impossible.'
                );
            }
            // Une place se libère : un trajet complet redevient réservable.
            if (TripStatus::FULL === $trip->getStatus()) {
                $trip->setStatus(TripStatus::PUBLISHED);
            }
            return true;
        }

        if (\in_array($after, [BookingStatus::COMPLETED, BookingStatus::NO_SHOW], true)) {
            if (!$isDriver && !$isAdmin) {
                throw new AccessDeniedHttpException('Seul le conducteur peut clôturer une réservation.');
            }
            if (!\in_array($trip->getStatus(), [TripStatus::IN_PROGRESS, TripStatus::COMPLETED], true)) {
                throw new UnprocessableEntityHttpException('Le trajet doit être en cours ou terminé.');
            }

            return false;
        }

        $after = $booking->getStatus();

        if (!$after instanceof BookingStatus) {
            throw new \LogicException('Le statut demandé est invalide.');
        }

        throw new UnprocessableEntityHttpException(
            sprintf('Changement de statut impossible : %s → %s.', $before->value, $after->value)
        );
    }

    /**
     * Nombre de places déjà prises sur un trajet : réservations `confirmed` et `completed` (les annulées et les
     * absences libèrent leurs places).
     *
     * Calculé par une requête sql, et non à partir de la collection `Trip::$bookings`, puis être certain de lire l'état
     * à jour de la base une fois le verrou posé.
     *
     * @param Trip $trip
     * @return int
     */
    private function countSeatsTaken(Trip $trip): int
    {
        return (int) $this->entityManager->createQuery(
            'SELECT COALESCE(SUM(b.seatsBooked), 0) FROM ' . Booking::class . ' b
             WHERE b.trip = :trip AND b.status IN (:statuses)'
        )
            ->setParameter('trip', $trip)
            ->setParameter('statuses', [BookingStatus::CONFIRMED->value, BookingStatus::COMPLETED->value])
            ->getSingleScalarResult();
    }
}
