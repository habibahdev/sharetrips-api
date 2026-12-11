<?php

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Type\NotificationType;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final readonly class NotificationService
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Notifie une nouvelle réservation : confirmation pour le passager, information pour le conducteur.
     *
     * @param Booking $booking
     * @return void
     */
    public function createdBooking(Booking $booking): void
    {
        $trip = $booking->getTrip();
        $passenger = $booking->getPassenger();

        $this->notify(
            $passenger,
            NotificationType::BOOKING_CONFIRMED,
            'Réservation confirmée',
            sprintf(
                'Votre réservation de %d place(s) pour le trajet %s est confirmée',
                $booking->getSeatsBooked(),
                $this->route($trip)
            ),
            'booking',
            $booking->getId()
        );

        $this->notify(
            $trip->getDriver(),
            NotificationType::BOOKING_CONFIRMED,
            'Nouvelle réservation',
            sprintf(
                '%s a réservé %d place(s) sur votre trajet %s',
                $passenger->getFirstname(),
                $booking->getSeatsBooked(),
                $this->route($trip)
            ),
            'booking',
            $booking->getId()
        );
    }

    /**
     * Prévient le conducteur qu'un passager a annulé sa réservation.
     *
     * @param Booking $booking
     * @return void
     */
    public function cancelledBooking(Booking $booking): void
    {
        $trip = $booking->getTrip();

        $this->notify(
            $trip->getDriver(),
            NotificationType::BOOKING_CANCELLED,
            'Réservation annulée',
            sprintf(
                '%s a annulé sa réservation de %d place(s) sur votre trajet %s',
                $booking->getPassenger()->getFirstname(),
                $booking->getSeatsBooked(),
                $this->route($trip)
            ),
            'booking',
            $booking->getId()
        );
    }

    /**
     * Prévient chaque passager dont la réservation vient d'être annulée avec le trajet.
     *
     * @param Trip $trip
     * @param list<User> $passengers passagers dont la réservation vient d'être annulée
     * @return void
     */
    public function cancelledTrip(Trip $trip, array $passengers): void
    {
        foreach ($passengers as $passenger) {
            $this->notify(
                $passenger,
                NotificationType::TRIP_CANCELLED,
                'Trajet annulé',
                sprintf('Le trajet %s a été annulé par le conducteur', $this->route($trip)),
                'trip',
                $trip->getId()
            );
        }
    }

    /**
     * Prévient les passagers ayant une réservation `confirmed` qu'un détail du trajet (ou de ses arrêts) a changé.
     *
     * @param Trip $trip
     * @return void
     */
    public function updatedTrip(Trip $trip): void
    {
        foreach ($trip->getBookings() as $booking) {
            if (BookingStatus::CONFIRMED !== $booking->getStatus()) {
                continue;
            }
            $passenger = $booking->getPassenger();
            if ($this->hasUnread($passenger, Notificationtype::TRIP_UPDATED, 'trip', $trip->getId())) {
                continue;
            }
            $this->notify(
                $passenger,
                NotificationType::TRIP_UPDATED,
                'Trajet modifié',
                sprintf(
                    'Le conducteur a modifié le trajet %s : consultez les nouveaux détails',
                    $this->route($trip)
                ),
                'trip',
                $trip->getId()
            );
        }
    }

    /**
     * Prévient le passager et le conducteur qu'un paiement est confirmé, sauf la personne qui vient de la confirmer.
     * Quand c'est un admin qui confirme, les deux parties sont donc prévenues ; quand c'est ke conducteur (espèces),
     * seul le passager l'est.
     *
     * @param Payment $payment
     * @return void
     */
    public function confirmedPayment(Payment $payment): void
    {
        $booking = $payment->getBooking();
        $trip = $booking->getTrip();

        foreach ([$booking->getPassenger(), $trip->getDriver()] as $recipient) {
            if ($recipient->getId() === $payment->getConfirmedBy()?->getId()) {
                continue;
            }

            $this->notify(
                $recipient,
                NotificationType::PAYMENT_CONFIRMED,
                'Paiement confirmé',
                sprintf(
                    'Le paiement de %s %s pour le trajet s% est confirmé',
                    $payment->getAmount(),
                    $payment->getCurrency(),
                    $this->route($trip)
                ),
                'payment',
                $payment->getId()
            );
        }
    }

    /**
     * Prévient l'autre participant d'une conversation qu'il a reçu un message.
     *
     * @param Message $message
     * @return void
     */
    public function newMessage(Message $message): void
    {
        $conversation = $message->getConversation();
        $sender = $message->getSender();
        $recipient = $sender->getId() === $conversation->getDriver()->getId()
            ? $conversation->getPassenger()
            : $conversation->getDriver();

        $alreadyNotified = (int) $this->entityManager->createQuery(
            'select count(n.id)
                 from ' . Notification::class . ' n
                 where n.recipient = :recipient
                 and n.type = :type
                 and n.isRead = false
                 and n.relatedEntityType = :relatedType
                 and n.relatedEntityId = :relatedId'
        )
            ->setParameter('recipient', $recipient)
            ->setParameter('type', NotificationType::NEW_MESSAGE->value)
            ->setParameter('relatedType', 'conversation')
            ->setParameter('relatedId', $conversation->getId())
            ->getSingleScalarResult();
        if ($alreadyNotified > 0) {
            return;
        }

        $this->notify(
            $recipient,
            NotificationType::NEW_MESSAGE,
            'Nouveau message',
            sprintf(
                '%s vous a envoyé un message à propos du trajet %s',
                $sender->getFirstname(),
                $this->route($conversation->getTrip())
            ),
            'conversation',
            $conversation->getId()
        );
    }

    /**
     * Prévient un utilisateur qu'il vient de recevoir un avis.
     *
     * @param Review $review
     * @return void
     */
    public function newReview(Review $review): void
    {
        $this->notify(
            $review->getReviewedUser(),
            NotificationType::NEW_REVIEW,
            'Nouvel avis',
            sprintf(
                '%s vous a attribué %d/5',
                $review->getAuthor()->getFirstname(),
                $review->getRating()
            ),
            'review',
            $review->getId()
        );
    }

    /**
     * Construit une notification et la confie à doctrine.
     *
     * @param User $recipient
     * @param NotificationType $type
     * @param string $title
     * @param string $message
     * @param string|null $relatedEntityType nature de l'objet concerné : booking, trip, payment, review, conversation
     * @param int|null $relatedEntityId identifiant de l'objet
     * @return void
     */
    private function notify(
        User $recipient,
        NotificationType $type,
        string $title,
        string $message,
        ?string $relatedEntityType = null,
        ?int $relatedEntityId = null
    ): void {
        $notification = new Notification()
            ->setRecipient($recipient)
            ->setType($type)
            ->setTitle($title)
            ->setMessage($message)
            ->setRelatedEntityType($relatedEntityType)
            ->setRelatedEntityId($relatedEntityId);
        $this->entityManager->persist($notification);
    }

    /**
     * Indique si le destinataire a déjà une notification non lue du type donné pour l'objet désigné.
     *
     * @param User $recipient
     * @param NotificationType $type
     * @param string $relatedType
     * @param int|null $relatedId
     * @return bool
     */
    private function hasUnread(User $recipient, NotificationType $type, string $relatedType, ?int $relatedId): bool
    {
        return (int) $this->entityManager->createQuery(
            'select count(n.id)
                 from ' . Notification::class . ' n
                 where n.recipient = :recipient
                 and n.type = :type
                 and n.isRead = false
                 and n.relatedEntityType = :relatedType
                 and n.relatedEntityId = :relatedId'
        )
                ->setParameter('recipient', $recipient)
                ->setParameter('type', $type->value)
                ->setParameter('relatedType', $relatedType)
                ->setParameter('relatedId', $relatedId)
                ->getSingleScalarResult() > 0;
    }

    /**
     * Description lisible d'un trajet pour les messages, par exemple "Rouen → Paris.
     *
     * @param Trip $trip
     * @return string
     */
    private function route(Trip $trip): string
    {
        return sprintf('%s -> %s', $trip->getDeparture(), $trip->getDestination());
    }
}
