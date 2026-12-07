<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class BookingFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [TripFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $claire = $this->getReference('user_claire', User::class);
        $david = $this->getReference('user_david', User::class);
        $emma = $this->getReference('user_emma', User::class);
        $tripParis = $this->getReference('trip_paris', Trip::class);
        $tripLeHavre = $this->getReference('trip_le_havre', Trip::class);
        $tripDone = $this->getReference('trip_done', Trip::class);
        $tripLive = $this->getReference('trip_live', Trip::class);
        $tripCancelled = $this->getReference('trip_cancelled', Trip::class);

        // reste 2 places
        $bookingParis = $this->createBooking(
            $manager,
            $claire,
            $tripParis,
            1,
            BookingStatus::CONFIRMED,
            'booking_paris'
        );
        // trajet complet
        $this->createBooking(
            $manager,
            $claire,
            $tripLeHavre,
            1,
            BookingStatus::CONFIRMED,
            'booking_le_havre_claire'
        );
        $bookingLeHavreDavid = $this->createBooking(
            $manager,
            $david,
            $tripLeHavre,
            1,
            BookingStatus::CONFIRMED,
            'booking_le_havre_david'
        );
        $bookingDone = $this->createBooking(
            $manager,
            $claire,
            $tripDone,
            2,
            BookingStatus::COMPLETED,
            'booking_done'
        );
        $this->createBooking(
            $manager,
            $david,
            $tripDone,
            1,
            BookingStatus::NO_SHOW,
            'booking_no_show'
        );
        $bookingLive = $this->createBooking(
            $manager,
            $emma,
            $tripLive,
            1,
            BookingStatus::CONFIRMED,
            'booking_live'
        );
        $this->createBooking(
            $manager,
            $david,
            $tripCancelled,
            1,
            BookingStatus::CANCELLED,
            'booking_cancelled'
        );
        $manager->flush();
    }

    private function createBooking(
        ObjectManager $manager,
        User $passenger,
        Trip $trip,
        int $seats,
        BookingStatus $status,
        string $reference
    ): Booking {
        $booking = new Booking()
            ->setPassenger($passenger)
            ->setTrip($trip)
            ->setPricePerSeat((string) $trip->getPricePerSeat())
            ->setSeatsBooked($seats)
            ->setStatus($status);

        $trip->addBooking($booking);
        $passenger->addBooking($booking);
        $manager->persist($booking);
        $this->addReference($reference, $booking);
        return $booking;
    }
}
