<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Enum\Method\PaymentMethod;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\PaymentStatus;
use App\Entity\Payment;
use App\Entity\User;
use App\Service\NotificationService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles métier des écritures sur un paiement.
 *
 * Opérations concernées (déclarées dans `Payment` via `processor: PaymentProcessor::class`) :
 *  - `POST /api/payments` : créer un paiement pour une réservation ;
 *  - `PATCH /api/payments/{id}` : changer son statut.
 *
 *  Il n'y a pas de `DELETE`.
 *
 *  CRÉATION
 *  - seul le passager de la réservation peut payer (403) ;
 *  - la réservation doit être `confirmed` ou `completed` (422) ;
 *  - un seul paiement « actif » (`pending` ou `succeeded`) par réservation (422) : après un `failed` ou un
 *    `cancelled`, on peut réessayer ;
 *  - le montant est TOUJOURS celui de la réservation, la devise est `EUR` et le statut initial `pending` :
 *    le client choisit seulement la réservation et le mode de paiement.
 *
 *  MODIFICATION DE STATUT
 *
 *  | Transition | Qui peut la demander |
 *  |--------------------------|----------------------------------------------------------------|
 *  | pending → cancelled | le passager (ou un admin) |
 *  | pending → succeeded | le conducteur pour un paiement `cash`, un admin pour tout |
 *  | pending → failed | le conducteur pour un paiement `cash`, un admin pour tout |
 *  | succeeded → refunded | un admin |
 *
 *  Une transition qui n'existe pas dans ce tableau est refusée avec un 422 ; une transition qui existe mais que
 *  l'utilisateur n'a pas le droit de demander est refusée avec un 403. `refunded`, `failed` et `cancelled` sont finaux.
 *  Passer à `succeeded` renseigne `paidAt` et `confirmedBy`, et notifie les parties concernées.
 *
 *  PAIEMENT PAR CARTE : aucun prestataire (Stripe...) n'est branché. En attendant, seul un admin peut confirmer un
 *  paiement par carte : il joue le rôle du futur webhook du prestataire. L'intégration viendra dans
 *  `prepareCreation()` (création de l'intention de paiement) et dans un endpoint de webhook.
 *
 *  CONCURRENCE : à la création, la réservation est verrouillée dans une transaction pour empêcher deux paiements
 *  simultanés (double clic, requêtes parallèles).
 *
 *  Câblage (`config/services.yaml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persist_processor`.
 *
 * @implements ProcessorInterface<Payment, Payment>
 */
final readonly class PaymentProcessor implements ProcessorInterface
{
    /**
     * Transitions possibles, indépendamment de la personne qui les demande, indexées par le statut d'origine.
     * L'autorisation de la personne est vérifiée séparément, dans {@see self::prepareUpdate()}
     *
     * @var array<string, list<PaymentStatus>>
     */
    private const TRANSITIONS = [
        'pending' => [PaymentStatus::SUCCEEDED, PaymentStatus::FAILED, PaymentStatus::CANCELLED],
        'succeeded' => [PaymentStatus::REFUNDED]
    ];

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
     * @return Payment
     * @throws AccessDeniedHttpException l'utilisateur n'a pas le droit d'effectuer cette action (403)
     * @throws UnprocessableEntityHttpException réservation non payable, paiement déjà actif, transition impossible
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Payment
    {
        $user = $this->security->getUser();
        if (!$data instanceof Payment || !$user instanceof User) {
            throw new \LogicException('Un paiement et un utilisateur authentifié sont requis');
        }

        return $this->entityManager->wrapInTransaction(
            function () use ($data, $operation, $user, $uriVariables, $context): Payment {
                if ($operation instanceof Post) {
                    $this->entityManager->lock($data->getBooking(), LockMode::PESSIMISTIC_WRITE);
                    $this->prepareCreation($data, $user);
                } else {
                    $this->prepareUpdate($data, $user);
                }
                return $this->processor->process($data, $operation, $uriVariables, $context);
            }
        );
    }

    /**
     * Contrôle un nouveau paiement et le complète (montant, devise, statut)
     *
     * @param Payment $payment
     * @param User $user
     * @return void
     * @throws AccessDeniedHttpException l'utilisateur n'est pas le passager de la réservation (403)
     * @throws UnprocessableEntityHttpException réservation non payable ou paiement déjà actif (422)
     */
    private function prepareCreation(Payment $payment, User $user): void
    {
        $booking = $payment->getBooking();
        if ($booking->getPassenger()?->getId() !== $user->getId()) {
            throw new AccessDeniedHttpException('Seul le passager peut payer sa réservation');
        }
        if (!\in_array($booking->getStatus(), [BookingStatus::CONFIRMED, BookingStatus::COMPLETED], true)) {
            throw new UnprocessableEntityHttpException('Cette réservation ne peut pas être payée');
        }
        $active = (int) $this->entityManager->createQuery(
            'select count(p.id) from ' . Payment::class . ' p where p.booking = :booking
            and p.status in (:statuses)'
        )
            ->setParameter('booking', $booking)
            ->setParameter('statuses', [PaymentStatus::PENDING->value, PaymentStatus::SUCCEEDED->value])
            ->getSingleScalarResult();
        if ($active > 0) {
            throw new UnprocessableEntityHttpException(
                'Un paiement est déjà en cours ou effectué pour cette réservation'
            );
        }
        $payment->setAmount((string) $booking->getTotalPrice());
        $payment->setCurrency('EUR');
        $payment->setStatus(PaymentStatus::PENDING);

        // pour le paiement par carte, ça sera ici par la suite
    }

    /**
     * Contrôle un changement de statut de paiement : transition possible, puis personne autorisée.
     * Une confirmation (`succeeded`) renseigne `paidAt` et `confirmedBy` et déclenche les modifications.
     * Le statut d'origine est lu dans l'UnitOfWork : lors d'un patch, l'entité contient déjà le nouveau statut
     *
     * @param Payment $payment
     * @param User $user
     * @return void
     * @throws \LogicException si le statut d'origine est introuvable
     * @throws UnprocessableEntityHttpException transition inexistante (422)
     * @throws AccessDeniedHttpException transition existante mais interdite à cet utilisateur (403)
     */
    private function prepareUpdate(Payment $payment, User $user): void
    {
        $original = $this->entityManager->getUnitOfWork()->getOriginalEntityData($payment);
        $before = $original['status'] ?? null;
        if (\is_string($before)) {
            $before = PaymentStatus::from($before);
        }
        if (!$before instanceof PaymentStatus) {
            throw new \LogicException("Impossible de déterminer le statut d'origine du paiement.");
        }

        $after = $payment->getStatus();
        if ($after === $before) {
            return;
        }
        if (!\in_array($after, self::TRANSITIONS[$before->value] ?? [], true)) {
            throw new UnprocessableEntityHttpException(
                sprintf('Changement de statut impossible : %s → %s.', $before->value, $after->value)
            );
        }

        $booking = $payment->getBooking();
        $isAdmin = $this->security->isGranted('ROLE_ADMIN');
        $isPassenger = $booking->getPassenger()?->getId() === $user->getId();
        $isDriver = $booking->getTrip()->getDriver()?->getId() === $user->getId();

        // Qui a le droit de demander la transition vers le statut cible ?
        $permitted = match ($after) {
            PaymentStatus::CANCELLED => $isPassenger || $isAdmin,
            PaymentStatus::SUCCEEDED, PaymentStatus::FAILED => $isAdmin
                || ($isDriver && PaymentMethod::CASH === $payment->getMethod()),
            PaymentStatus::REFUNDED => $isAdmin
        };
        if (!$permitted) {
            throw new AccessDeniedHttpException(
                "Vous n'êtes pas autorisé à effectuer ce changement de statut."
            );
        }

        if (PaymentStatus::SUCCEEDED === $after) {
            $payment->setPaidAt(new \DateTimeImmutable());
            $payment->setConfirmedBy($user);
            $this->notifications->confirmedPayment($payment);
        }
    }
}
