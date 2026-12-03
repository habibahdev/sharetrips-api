<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Enum\Type\VehicleType;
use App\Entity\Vehicle;
use App\Tests\Unit\EntityFactoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class VehicleTest extends TestCase
{
    use EntityFactoryTrait;

    public function testNewVehiculeIsActiveWithoutOwnerNorTrips(): void
    {
        $vehicle = new Vehicle();

        self::assertTrue($vehicle->isActive());
        self::assertNull($vehicle->getOwner());
        self::assertCount(0, $vehicle->getTrips());
    }

    public function testAccessorsStoreTheirValues(): void
    {
        $owner = $this->createUser(1, 'Alice');

        $vehicle = new Vehicle()
            ->setOwner($owner)
            ->setBrand('Renault')
            ->setModel('Clio')
            ->setLicensePlate('AB-123-CD')
            ->setColor('bleu')
            ->setType(VehicleType::CAR)
            ->setSeats(4)
            ->setIsActive(false);

        self::assertSame($owner, $vehicle->getOwner());
        self::assertSame('Renault', $vehicle->getBrand());
        self::assertSame('Clio', $vehicle->getModel());
        self::assertSame('AB-123-CD', $vehicle->getLicensePlate());
        self::assertSame('bleu', $vehicle->getColor());
        self::assertSame(VehicleType::CAR, $vehicle->getType());
        self::assertSame(4, $vehicle->getSeats());
        self::assertFalse($vehicle->isActive());
    }

    public function testColorIsOptional(): void
    {
        $vehicle = new Vehicle()->setColor('rouge');

        $vehicle->setColor(null);

        self::assertNull($vehicle->getColor());
    }

    public function testAddTripSynchronizesBothSidesOfTheRelation(): void
    {
        $vehicle = new Vehicle();
        $trip = $this->createTrip($this->createUser(1));

        $vehicle->addTrip($trip);

        self::assertCount(1, $vehicle->getTrips());
        self::assertSame($vehicle, $trip->getVehicle());
    }

    public function testAddingTheSameTripTwiceDoesNotDuplicateIt(): void
    {
        $vehicle = new Vehicle();
        $trip = $this->createTrip($this->createUser(1));

        $vehicle->addTrip($trip)->addTrip($trip);

        self::assertCount(1, $vehicle->getTrips());
    }

    public function testRemoveTripClearsTheVehicleOnTheTrip(): void
    {
        $vehicle = new Vehicle();
        $trip = $this->createTrip($this->createUser(1));
        $vehicle->addTrip($trip);

        $vehicle->removeTrip($trip);

        self::assertCount(0, $vehicle->getTrips());
        self::assertNull($trip->getVehicle());
    }

    public function testRemovingATripOfAnotherVehicleLeavesItUntouched(): void
    {
        $vehicle = new Vehicle();
        $other = new Vehicle();
        $trip = $this->createTrip($this->createUser(1));
        $other->addTrip($trip);

        $vehicle->removeTrip($trip);

        self::assertSame($other, $trip->getVehicle());
    }

    #[DataProvider('seatsProvider')]
    public function testSeatsMustBeBetweenOneAndEight(int $seats, int $expectedViolations): void
    {
        $vehicle = new Vehicle()->setSeats($seats);

        $violations = $this->validator()->validateProperty($vehicle, 'seats');

        self::assertCount($expectedViolations, $violations);
    }

    public static function seatsProvider(): iterable
    {
        yield 'zéro place' => [0, 1];
        yield 'une place (minimum)' => [1, 0];
        yield 'quatre places' => [4, 0];
        yield 'huit places (maximum)' => [8, 0];
        yield 'neuf places' => [9, 1];
        yield 'nombre négatif' => [-1, 1];
    }

    public static function requiredTextFieldsProvider(): iterable
    {
        yield 'marque' => ['brand'];
        yield 'modèle' => ['model'];
        yield 'plaque' => ['licensePlate'];
    }

    #[DataProvider('requiredTextFieldsProvider')]
    public function testBrandModelAndPlateCannotBeBlank(string $property): void
    {
        $blank = new Vehicle()
            ->setBrand('')
            ->setModel('')
            ->setLicensePlate('');
        $filled = new Vehicle()
            ->setBrand('Renault')
            ->setModel('Clio')
            ->setLicensePlate('AB-123-CD');

        self::assertCount(1, $this->validator()->validateProperty($blank, $property));
        self::assertCount(0, $this->validator()->validateProperty($filled, $property));
    }

    private function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }
}
