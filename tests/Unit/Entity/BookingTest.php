<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Booking;
use App\Entity\Enum\Status\BookingStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingTest extends TestCase
{
    #[DataProvider('totalPriceProvider')]
    public function testTotalPriceIsUnitPriceTimeSeats(string $unitPrice, int $seats, string $expected): void
    {
        $booking = new Booking()->setPricePerSeat($unitPrice)->setSeatsBooked($seats);
        self::assertSame($expected, $booking->getTotalPrice());
    }

    public function testTotalPriceDoesNotDependOnSetterOrder(): void
    {
        $booking = new Booking()->setSeatsBooked(2)->setPricePerSeat('12.50');
        self::assertSame('25.00', $booking->getTotalPrice());
    }

    public function testTotalPriceIsRecomputedWhenSeatsChange(): void
    {
        $booking = new Booking()->setPricePerSeat('10.00')->setSeatsBooked(1);
        self::assertSame('10.00', $booking->getTotalPrice());
        $booking->setSeatsBooked(3);
        self::assertSame('30.00', $booking->getTotalPrice());
    }

    public function testTotalPriceIsUnknownUntilPriceAndSeatsAreSet(): void
    {
        $booking = new Booking()->setSeatsBooked(2);
        self::assertNull($booking->getTotalPrice());
    }

    public function testNewBookingIsConfirmedWithoutPayments(): void
    {
        $booking = new Booking();
        self::assertSame(BookingStatus::CONFIRMED, $booking->getStatus());
        self::assertCount(0, $booking->getPayments());
    }

    public static function totalPriceProvider(): iterable
    {
        yield 'une place' => ['12.50', 1, '12.50'];
        yield 'deux places' => ['12.50', 2, '25.00'];
        yield 'prix à une décimale' => ['8.5', 3, '25.50'];
        yield 'trajet gratuit' => ['0.00', 4, '0.00'];
        yield 'sans erreur d\'arrondi flottant' => ['0.10', 3, '0.30'];
    }
}
