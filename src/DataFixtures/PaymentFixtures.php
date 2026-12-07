<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Enum\Method\PaymentMethod;
use App\Entity\Enum\Status\PaymentStatus;
use App\Entity\Payment;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class PaymentFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [BookingFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        /** @var User $alice */
        $alice = $this->getReference('user_alice', User::class);

        /** @var User $admin */
        $admin = $this->getReference('user_admin', User::class);

        /** @var Booking $bookingParis */
        $bookingParis = $this->getReference('booking_paris', Booking::class);

        /** @var Booking $bookingDone */
        $bookingDone = $this->getReference('booking_done', Booking::class);

        /** @var Booking $bookingLeHavreDavid */
        $bookingLeHavreDavid = $this->getReference(
            'booking_le_havre_david',
            Booking::class
        );

        /** @var Booking $bookingLive */
        $bookingLive = $this->getReference('booking_live', Booking::class);

        $this->createPayment(
            $manager,
            $bookingParis,
            PaymentMethod::CASH,
            PaymentStatus::PENDING,
            null,
            null,
            'payment_pending'
        );

        $this->createPayment(
            $manager,
            $bookingDone,
            PaymentMethod::CASH,
            PaymentStatus::SUCCEEDED,
            $alice,
            '-9 days',
            'payment_cash_done'
        );

        $this->createPayment(
            $manager,
            $bookingLeHavreDavid,
            PaymentMethod::CARD,
            PaymentStatus::PENDING,
            null,
            null,
            'payment_le_havre'
        );

        $this->createPayment(
            $manager,
            $bookingLive,
            PaymentMethod::CARD,
            PaymentStatus::SUCCEEDED,
            $admin,
            '-1 hour',
            'payment_live'
        );

        $manager->flush();
    }

    private function createPayment(
        ObjectManager $manager,
        Booking $booking,
        PaymentMethod $method,
        PaymentStatus $status,
        ?User $confirmedBy,
        ?string $paidAt,
        string $reference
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

        $manager->persist($payment);

        $this->addReference($reference, $payment);

        return $payment;
    }
}
