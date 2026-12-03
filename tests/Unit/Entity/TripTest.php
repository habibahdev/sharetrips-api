<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trip;
use App\Tests\Unit\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;

final class TripTest extends TestCase
{
    use EntityFactoryTrait;

    public function testNewTripIsPublishedWithoutBookingsOrStops(): void
    {
        $trip = new Trip();
        self::assertSame(TripStatus::PUBLISHED, $trip->getStatus());
        self::assertCount(0, $trip->getBookings());
        self::assertCount(0, $trip->getTripStops());
    }

    public function testOnlyConfirmedAndCompletedBookingsTakeSeats(): void
    {
        $trip = $this->createTrip($this->createUser(1), 6);
        $this->createBooking($trip, $this->createUser(2), 1, BookingStatus::CONFIRMED, 1);
        $this->createBooking($trip, $this->createUser(3), 2, BookingStatus::COMPLETED, 2);
        $this->createBooking($trip, $this->createUser(4), 2, BookingStatus::CANCELLED, 3);
        $this->createBooking($trip, $this->createUser(5), 1, BookingStatus::NO_SHOW, 4);
        self::assertSame(3, $trip->getSeatsBooked());
        self::assertSame(3, $trip->getSeatsAvailable());
    }

    public function testSeatsAvailableEqualsSeatsOfferedWithoutBookings(): void
    {
        $trip = $this->createTrip($this->createUser(1), 4);
        self::assertSame(4, $trip->getSeatsAvailable());
    }

    public function testSeatsAvailableNeverGoesBelowZero(): void
    {
        $trip = $this->createTrip($this->createUser(1), 1);
        $this->createBooking($trip, $this->createUser(2), 3);
        self::assertSame(0, $trip->getSeatsAvailable());
    }
}
