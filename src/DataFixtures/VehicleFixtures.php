<?php

namespace App\DataFixtures;

use App\Entity\Enum\Type\VehicleType;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class VehicleFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [UserFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $alice = $this->getReference('user_alice', User::class);
        $bob = $this->getReference('user_bob', User::class);

        $clio = $this->createVehicle(
            $manager,
            $alice,
            'Renault',
            'Clio',
            'AB-123-CD',
            'bleu',
            VehicleType::CAR,
            4,
            'vehicle_clio',
        );
        $this->createVehicle(
            $manager,
            $alice,
            'Peugeot',
            'Expert',
            'EF-456-GH',
            'blanc',
            VehicleType::VAN,
            8,
            'vehicle_expert',
        );

        $c3 = $this->createVehicle(
            $manager,
            $bob,
            'Citroën',
            'C3',
            'IJ-789-KL',
            'rouge',
            VehicleType::CAR,
            4,
            'vehicle_c3',
        );
        $this->createVehicle(
            $manager,
            $bob,
            'Dacia',
            'Sandero',
            'MN-012-OP',
            'gris',
            VehicleType::CAR,
            4,
            'vehicle_sandero',
            false,
        );
        $manager->flush();
    }

    private function createVehicle(
        ObjectManager $manager,
        User $owner,
        string $brand,
        string $model,
        string $licensePlate,
        string $color,
        VehicleType $type,
        int $seats,
        string $reference,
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
        $manager->persist($vehicle);
        $this->addReference($reference, $vehicle);
        return $vehicle;
    }
}
