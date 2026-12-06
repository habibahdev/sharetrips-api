<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Conversation;
use App\Entity\Enum\Method\PaymentMethod;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\PaymentStatus;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Enum\Status\UserStatus;
use App\Entity\Enum\Type\NotificationType;
use App\Entity\Enum\Type\VehicleType;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    /** Mot de passe de tous les comptes de test */
    public const PASSWORD = 'password';

    private ObjectManager $manager;

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;

        // --- Utilisateurs --------------------------------------------------
        $admin = $this->createUser(
            'admin@apiplatform.test',
            'Admin',
            'Admin',
            '0000000000',
            ['ROLE_ADMIN']
        );
        $alice = $this->createUser(
            'alice@apiplatform.test',
            'Alice',
            'Martin',
            '0611111111'
        );
        $bob = $this->createUser(
            'bob@apiplatform.test',
            'Bob',
            'Durand',
            '0622222222'
        );
        $claire = $this->createUser(
            'claire@covoit.test',
            'Claire',
            'Petit',
            '0633333333'
        );
        $david = $this->createUser(
            'david@covoit.test',
            'David',
            'Moreau',
            '0644444444'
        );
        $emma = $this->createUser(
            'emma@covoit.test',
            'Emma',
            'Leroy',
            '0655555555'
        );
        $this->createUser(
            'banned@apiplatform.test',
            'Banni',
            'Test',
            '0666666666',
            [],
            UserStatus::BANNED
        );

        // --- Véhicules -----------------------------------------------------
        $clio = $this->createVehicle(
            $alice,
            'Renault',
            'Clio',
            'AB-123-CD',
            'bleu',
            VehicleType::CAR,
            4
        );
        $this->createVehicle(
            $alice,
            'Peugeot',
            'Expert',
            'EF-456-GH',
            'blanc',
            VehicleType::VAN,
            8
        );

        $c3 = $this->createVehicle(
            $bob,
            'Citroën',
            'C3',
            'IJ-789-KL',
            'rouge',
            VehicleType::CAR,
            4
        );
        $this->createVehicle(
            $bob,
            'Dacia',
            'Sandero',
            'MN-012-OP',
            'gris',
            VehicleType::CAR,
            4,
            false
        );

        // --- Trajets (un par statut) --------------------------------------
        $tripParis = $this->createTrip(
            $alice,
            $clio,
            'Rouen',
            'Paris',
            '+5 days 08:00',
            120,
            '12.50',
            3,
            TripStatus::PUBLISHED
        );
        $this->addTripStop(
            $tripParis,
            'Vernon',
            1,
            40
        );
        $this->addTripStop(
            $tripParis,
            'Mantes-la-Jolie',
            2,
            75
        );

        $tripLeHavre = $this->createTrip(
            $alice,
            $clio,
            'Rouen',
            'Le Havre',
            '+3 days 18:00',
            75,
            '8.00',
            2,
            TripStatus::FULL
        );

        $tripCaen = $this->createTrip(
            $bob,
            $c3,
            'Caen',
            'Rouen',
            '+7 days 07:30',
            90,
            '10.00',
            3,
            TripStatus::PUBLISHED
        );
        $this->addTripStop(
            $tripCaen,
            'Lisieux',
            1,
            45
        );

        $tripDone = $this->createTrip(
            $alice,
            $clio,
            'Paris',
            'Rouen',
            '-10 days 17:00',
            120,
            '12.50',
            3,
            TripStatus::COMPLETED
        );
        $tripLive = $this->createTrip(
            $bob,
            $c3,
            'Rouen',
            'Lille',
            '-2 hours',
            180,
            '20.00',
            3,
            TripStatus::IN_PROGRESS
        );
        $tripCancelled = $this->createTrip(
            $bob,
            $c3,
            'Rouen',
            'Caen',
            '+2 days 09:00',
            90,
            '9.00',
            3,
            TripStatus::CANCELLED
        );

        // --- Réservations --------------------------------------------------
        // reste 2 places
        $bookingParis = $this->createBooking(
            $claire,
            $tripParis,
            1,
            BookingStatus::CONFIRMED
        );
        // trajet complet
        $this->createBooking(
            $claire,
            $tripLeHavre,
            1,
            BookingStatus::CONFIRMED
        );
        $bookingLeHavreDavid = $this->createBooking(
            $david,
            $tripLeHavre,
            1,
            BookingStatus::CONFIRMED
        );
        $bookingDone = $this->createBooking(
            $claire,
            $tripDone,
            2,
            BookingStatus::COMPLETED
        );
        $this->createBooking(
            $david,
            $tripDone,
            1,
            BookingStatus::NO_SHOW
        );
        $bookingLive = $this->createBooking(
            $emma,
            $tripLive,
            1,
            BookingStatus::CONFIRMED
        );
        $this->createBooking(
            $david,
            $tripCancelled,
            1,
            BookingStatus::CANCELLED
        );

        // --- Paiements -----------------------------------------------------
        $paymentPending = $this->createPayment(
            $bookingParis,
            PaymentMethod::CASH,
            PaymentStatus::PENDING
        );
        $paymentCashDone = $this->createPayment(
            $bookingDone,
            PaymentMethod::CASH,
            PaymentStatus::SUCCEEDED,
            $alice,
            '-9 days'
        );
        $this->createPayment(
            $bookingLeHavreDavid,
            PaymentMethod::CARD,
            PaymentStatus::PENDING
        );
        $this->createPayment(
            $bookingLive,
            PaymentMethod::CARD,
            PaymentStatus::SUCCEEDED,
            $admin,
            '-1 hour'
        );

        // --- Avis (trajet terminé) ----------------------------------------
        $reviewForAlice = $this->createReview(
            $bookingDone,
            $claire,
            $alice,
            5,
            'Trajet agréable, conducteur ponctuel.'
        );
        $reviewForClaire = $this->createReview(
            $bookingDone,
            $alice,
            $claire,
            4,
            'Passagère sympathique et ponctuelle.'
        );
        $this->applyRatings($reviewForAlice, $reviewForClaire);

        // --- Conversations et messages ------------------------------------
        $conversationParis = $this->createConversation(
            $tripParis,
            $claire,
            '-2 days 09:30'
        );
        $this->createMessage(
            $conversationParis,
            $claire,
            'Bonjour, je peux emporter une valise cabine ?',
            '-2 days 10:00',
            true
        );
        $this->createMessage(
            $conversationParis,
            $alice,
            'Bonjour Claire, oui pas de souci !',
            '-2 days 10:20',
            true
        );
        $last = $this->createMessage(
            $conversationParis,
            $claire,
            'Parfait, merci ! À dans 5 jours.',
            '-1 day 18:45'
        );
        $this->createMessage(
            $conversationParis,
            $alice,
            'Message supprimé par erreur.',
            '-1 day 19:00',
            false,
            true
        );
        $conversationParis->setLastMessageAt($last->getCreatedAt());

        $conversationCaen = $this->createConversation(
            $tripCaen,
            $david,
            '-4 hours'
        );
        $first = $this->createMessage(
            $conversationCaen,
            $david,
            'Bonjour, il reste de la place pour deux personnes ?',
            '-3 hours'
        );
        $conversationCaen->setLastMessageAt($first->getCreatedAt());

        // Les identifiants sont nécessaires pour les notifications : on enregistre d'abord.
        $manager->flush();

        // --- Notifications -------------------------------------------------
        $this->createNotification(
            $alice,
            NotificationType::BOOKING_CONFIRMED,
            'Nouvelle réservation',
            'Claire a réservé 1 place(s) sur votre trajet Rouen → Paris.',
            'booking',
            $bookingParis->getId()
        );
        $this->createNotification(
            $alice,
            NotificationType::NEW_REVIEW,
            'Nouvel avis',
            'Claire vous a attribué 5/5.',
            'review',
            $reviewForAlice->getId()
        );
        $this->createNotification(
            $claire,
            NotificationType::NEW_REVIEW,
            'Nouvel avis',
            'Alice vous a attribué 4/5.',
            'review',
            $reviewForClaire->getId()
        );
        $this->createNotification(
            $claire,
            NotificationType::PAYMENT_CONFIRMED,
            'Paiement confirmé',
            'Le paiement de 25.00 EUR pour le trajet Paris → Rouen est confirmé.',
            'payment',
            $paymentCashDone->getId(),
            true
        );
        $this->createNotification(
            $david,
            NotificationType::TRIP_CANCELLED,
            'Trajet annulé',
            'Le trajet Rouen → Caen a été annulé par le conducteur.',
            'trip',
            $tripCancelled->getId()
        );
        $this->createNotification(
            $bob,
            NotificationType::NEW_MESSAGE,
            'Nouveau message',
            'David vous a envoyé un message à propos du trajet Caen → Rouen.',
            'conversation',
            $conversationCaen->getId()
        );
        $this->createNotification(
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

    /**
     * @param string $email
     * @param string $firstName
     * @param string $lastName
     * @param string $phone
     * @param list<string> $roles
     * @param UserStatus $status
     * @return User
     */
    private function createUser(
        string $email,
        string $firstName,
        string $lastName,
        string $phone,
        array $roles = [],
        UserStatus $status = UserStatus::ACTIVE
    ): User {
        $user = new User()
            ->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setPhoneNumber($phone)
            ->setRoles($roles)
            ->setStatus($status)
            ->setIsVerified(true);
        $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
        $this->manager->persist($user);
        return $user;
    }

    private function createVehicle(
        User $owner,
        string $brand,
        string $model,
        string $licensePlate,
        string $color,
        VehicleType $type,
        int $seats,
        bool $active = true
    ): Vehicle {
        $vehicle = new Vehicle()
            ->setOwner($owner)
            ->setBrand($brand)
            ->setModel($model)
            ->setLicensePlate($licensePlate)
            ->setColor($color)
            ->setType($type)
            ->setSeats($seats)
            ->setIsActive($active);
        $this->manager->persist($vehicle);
        return $vehicle;
    }

    private function createTrip(
        User $driver,
        Vehicle $vehicle,
        string $departure,
        string $destination,
        string $departureAt,
        int $durationMinutes,
        string $pricePerSeats,
        int $seatsOffered,
        TripStatus $status
    ): Trip {
        $departureDate = new \DateTimeImmutable($departureAt);
        $trip = new Trip()
            ->setDriver($driver)
            ->setVehicle($vehicle)
            ->setDeparture($departure)
            ->setDestination($destination)
            ->setDepartureAt($departureDate)
            ->setEstimatedArrivalAt($departureDate->modify(sprintf('+%d minutes', $durationMinutes)))
            ->setPricePerSeat($pricePerSeats)
            ->setSeatsOffered($seatsOffered)
            ->setStatus($status);
        $this->manager->persist($trip);
        return $trip;
    }

    private function addTripStop(
        Trip $trip,
        string $address,
        int $position,
        int $minutesAfterDeparture
    ): void {
        $tripStop = new TripStop()
            ->setAddress($address)
            ->setPosition($position)
            ->setEstimatedArrivalAt(
                $trip->getDepartureAt()->modify(sprintf('+%d minutes', $minutesAfterDeparture))
            );
        $trip->addTripStop($tripStop);
    }

    private function createBooking(
        User $passenger,
        Trip $trip,
        int $seats,
        BookingStatus $status
    ): Booking {
        $booking = new Booking()
            ->setPassenger($passenger)
            ->setTrip($trip)
            ->setPricePerSeat((string) $trip->getPricePerSeat())
            ->setSeatsBooked($seats)
            ->setStatus($status);

        $trip->addBooking($booking);
        $passenger->addBooking($booking);
        $this->manager->persist($booking);
        return $booking;
    }

    private function createPayment(
        Booking $booking,
        PaymentMethod $method,
        PaymentStatus $status,
        ?User $confirmedBy = null,
        ?string $paidAt = null
    ): Payment {
        $payment = new Payment()
            ->setBooking($booking)
            ->setAmount((string) $booking->getTotalPrice())
            ->setMethod($method)
            ->setStatus($status);
        if (null !== $confirmedBy) {
            $payment->setConfirmedBy($confirmedBy);
        }
        if (null !== $paidAt) {
            $payment->setPaidAt(new \DateTimeImmutable($paidAt));
        }
        $booking->addPayment($payment);
        $this->manager->persist($payment);
        return $payment;
    }

    private function createReview(
        Booking $booking,
        User $author,
        User $reviewedUser,
        int $rating,
        string $comment
    ): Review {
        $review = new Review()
            ->setBooking($booking)
            ->setAuthor($author)
            ->setReviewedUser($reviewedUser)
            ->setRating($rating)
            ->setComment($comment);
        $this->manager->persist($review);
        return $review;
    }

    private function applyRatings(Review ...$reviews): void
    {
        $byUser = [];
        foreach ($reviews as $review) {
            $key = spl_object_id($review->getReviewedUser());
            $byUser[$key]['user'] = $review->getReviewedUser();
            $byUser[$key]['ratings'][] = $review->getRating();
        }
        foreach ($byUser as $row) {
            $count = \count($row['ratings']);
            $row['user']->setRatingCount($count)
                ->setRatingAverage(
                    number_format(
                        array_sum($row['ratings']) / $count,
                        2,
                        '.',
                        ''
                    )
                );
        }
    }

    private function createConversation(Trip $trip, User $passenger, string $createdAt): Conversation
    {
        $conversation = new Conversation()
            ->setTrip($trip)
            ->setDriver($trip->getDriver())
            ->setPassenger($passenger)
            ->setCreatedAt(new \DateTimeImmutable($createdAt));
        $this->manager->persist($conversation);
        return $conversation;
    }

    private function createMessage(
        Conversation $conversation,
        User $sender,
        string $content,
        string $sentAt,
        bool $read = false,
        bool $deleted = false
    ): Message {
        $date = new \DateTimeImmutable($sentAt);
        $message = new Message()
            ->setSender($sender)
            ->setContent($content);
        $conversation->addMessage($message);

        $this->forceDate($message, 'createdAt', $date);
        if ($read) {
            $message->markAsRead();
            $this->forceDate($message, 'readAt', $date->modify('+10 minutes'));
        }
        if ($deleted) {
            $message->setDeletedAt($date->modify('+1 minute'));
        }
        $this->manager->persist($message);
        return $message;
    }

    private function createNotification(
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
        $this->manager->persist($notification);
    }

    private function forceDate(object $entity, string $property, \DateTimeImmutable $date): void
    {
        new \ReflectionProperty($entity, $property)->setValue($entity, $date);
    }
}
