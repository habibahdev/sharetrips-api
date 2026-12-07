<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Conversation;
use App\Entity\Enum\Type\NotificationType;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Notification;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class NotificationFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [
            PaymentFixtures::class,
            ReviewFixtures::class,
            ConversationFixtures::class
        ];
    }

    public function load(ObjectManager $manager): void
    {
        /** @var User $alice */
        $alice = $this->getReference('user_alice', User::class);

        /** @var User $bob */
        $bob = $this->getReference('user_bob', User::class);

        /** @var User $claire */
        $claire = $this->getReference('user_claire', User::class);

        /** @var User $david */
        $david = $this->getReference('user_david', User::class);

        /** @var Booking $bookingParis */
        $bookingParis = $this->getReference('booking_paris', Booking::class);

        /** @var Payment $paymentPending */
        $paymentPending = $this->getReference('payment_pending', Payment::class);

        /** @var Payment $paymentCashDone */
        $paymentCashDone = $this->getReference('payment_cash_done', Payment::class);

        /** @var Review $reviewForAlice */
        $reviewForAlice = $this->getReference('review_for_alice', Review::class);

        /** @var Review $reviewForClaire */
        $reviewForClaire = $this->getReference('review_for_claire', Review::class);

        /** @var Trip $tripCancelled */
        $tripCancelled = $this->getReference('trip_cancelled', Trip::class);

        /** @var Conversation $conversationCaen */
        $conversationCaen = $this->getReference('conversation_caen', Conversation::class);

        // Nouvelle réservation
        $this->createNotification(
            $manager,
            $alice,
            NotificationType::BOOKING_CONFIRMED,
            'Nouvelle réservation',
            'Claire a réservé 1 place(s) sur votre trajet Rouen → Paris.',
            'booking',
            $bookingParis->getId()
        );

        // Nouvel avis pour Alice
        $this->createNotification(
            $manager,
            $alice,
            NotificationType::NEW_REVIEW,
            'Nouvel avis',
            'Claire vous a attribué 5/5.',
            'review',
            $reviewForAlice->getId()
        );

        // Nouvel avis pour Claire
        $this->createNotification(
            $manager,
            $claire,
            NotificationType::NEW_REVIEW,
            'Nouvel avis',
            'Alice vous a attribué 4/5.',
            'review',
            $reviewForClaire->getId()
        );

        // Paiement confirmé
        $this->createNotification(
            $manager,
            $claire,
            NotificationType::PAYMENT_CONFIRMED,
            'Paiement confirmé',
            'Le paiement de 25.00 EUR pour le trajet Paris → Rouen est confirmé.',
            'payment',
            $paymentCashDone->getId(),
            true
        );

        // Trajet annulé
        $this->createNotification(
            $manager,
            $david,
            NotificationType::TRIP_CANCELLED,
            'Trajet annulé',
            'Le trajet Rouen → Caen a été annulé par le conducteur.',
            'trip',
            $tripCancelled->getId()
        );

        // Nouveau message
        $this->createNotification(
            $manager,
            $bob,
            NotificationType::NEW_MESSAGE,
            'Nouveau message',
            'David vous a envoyé un message à propos du trajet Caen → Rouen.',
            'conversation',
            $conversationCaen->getId()
        );

        // Paiement en attente
        $this->createNotification(
            $manager,
            $alice,
            NotificationType::PAYMENT_CONFIRMED,
            'Paiement en attente',
            'Un paiement en espèces est en attente de votre confirmation.',
            'payment',
            $paymentPending->getId(),
            true
        );

        $manager->flush();
    }

    private function createNotification(
        ObjectManager $manager,
        User $recipient,
        NotificationType $type,
        string $title,
        string $message,
        string $relatedType,
        ?int $relatedId,
        bool $read = false
    ): void {
        $notification = new Notification()
            ->setRecipient($recipient)
            ->setType($type)
            ->setTitle($title)
            ->setMessage($message)
            ->setRelatedEntityType($relatedType)
            ->setRelatedEntityId($relatedId);

        if ($read) {
            $notification->markAsRead();
        }

        $manager->persist($notification);
    }
}
