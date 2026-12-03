<?php

namespace App\Tests\Unit;

use App\Entity\Booking;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Trip;
use App\Entity\User;

trait EntityFactoryTrait
{
    private function setId(object $entity, int $id): void
    {
        new \ReflectionProperty($entity, 'id')->setValue($entity, $id);
    }

    private function createUser(int $id, string $firstName = 'John'): User
    {
        $user = new User()
            ->setFirstName($firstName)
            ->setLastName('Test')
            ->setEmail(sprintf('user%d@test.dev', $id));
        $this->setId($user, $id);
        return $user;
    }

    private function createTrip(User $driver, int $seatsOffered = 3, int $id = 1): Trip
    {
        $trip = new Trip()
            ->setDriver($driver)
            ->setDeparture('Rouen')
            ->setDestination('Paris')
            ->setSeatsOffered($seatsOffered)
            ->setPricePerSeat('10.00');
        $this->setId($trip, $id);
        return $trip;
    }

    private function createBooking(Trip $trip, User $passenger, int $seats = 1, BookingStatus $status = BookingStatus::CONFIRMED, int $id = 1): Booking
    {
        $booking = new Booking()
            ->setPassenger($passenger)
            ->setPricePerSeat((string) $trip->getPricePerSeat())
            ->setSeatsBooked($seats)
            ->setStatus($status);
        $trip->addBooking($booking);
        $this->setId($booking, $id);
        return $booking;
    }
}
