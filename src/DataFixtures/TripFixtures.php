<?php

namespace App\DataFixtures;

use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class TripFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [VehicleFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $alice = $this->getReference('user_alice', User::class);
        $bob = $this->getReference('user_bob', User::class);
        $clio = $this->getReference('vehicle_clio', Vehicle::class);
        $c3 = $this->getReference('vehicle_c3', Vehicle::class);

        $tripParis = $this->createTrip(
            $manager,
            $alice,
            $clio,
            'Rouen',
            'Paris',
            '+5 days 08:00',
            120,
            '12.50',
            3,
            TripStatus::PUBLISHED,
            'trip_paris'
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
            $manager,
            $alice,
            $clio,
            'Rouen',
            'Le Havre',
            '+3 days 18:00',
            75,
            '8.00',
            2,
            TripStatus::FULL,
            'trip_le_havre'
        );

        $tripCaen = $this->createTrip(
            $manager,
            $bob,
            $c3,
            'Caen',
            'Rouen',
            '+7 days 07:30',
            90,
            '10.00',
            3,
            TripStatus::PUBLISHED,
            'trip_caen'
        );
        $this->addTripStop(
            $tripCaen,
            'Lisieux',
            1,
            45
        );

        $tripDone = $this->createTrip(
            $manager,
            $alice,
            $clio,
            'Paris',
            'Rouen',
            '-10 days 17:00',
            120,
            '12.50',
            3,
            TripStatus::COMPLETED,
            'trip_done'
        );
        $tripLive = $this->createTrip(
            $manager,
            $bob,
            $c3,
            'Rouen',
            'Lille',
            '-2 hours',
            180,
            '20.00',
            3,
            TripStatus::IN_PROGRESS,
            'trip_live'
        );
        $tripCancelled = $this->createTrip(
            $manager,
            $bob,
            $c3,
            'Rouen',
            'Caen',
            '+2 days 09:00',
            90,
            '9.00',
            3,
            TripStatus::CANCELLED,
            'trip_cancelled'
        );
        $manager->flush();
    }

    private function createTrip(
        ObjectManager $manager,
        User $driver,
        Vehicle $vehicle,
        string $departure,
        string $destination,
        string $departureAt,
        int $durationMinutes,
        string $pricePerSeats,
        int $seatsOffered,
        TripStatus $status,
        string $reference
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
        $manager->persist($trip);
        $this->addReference($reference, $trip);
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
}
