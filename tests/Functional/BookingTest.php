<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class BookingTest extends AbstractApiTestCase
{
    /**
     * Passager : ses réservations. Conducteur : celles de ses trajets. Admin : toutes.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function visibleBookingsProvider(): iterable
    {
        yield 'Claire (passagère)' => [self::CLAIRE, 3];
        yield 'David (passager)' => [self::DAVID, 3];
        yield 'Emma (passagère)' => [self::EMMA, 1];
        yield 'Alice (conductrice)' => [self::ALICE, 5];
        yield 'Bob (conducteur)' => [self::BOB, 2];
        yield 'admin' => [self::ADMIN, 7];
    }

    #[DataProvider('visibleBookingsProvider')]
    public function testBookingListIsFilteredByVisibility(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/bookings', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    public function testAPassengerCanBookAvailableSeats(): void
    {
        $trip = $this->caenTrip(self::EMMA);

        $response = $this->api('POST', '/api/bookings', self::EMMA, ['json' => ['trip' => $trip['@id'], 'seatsBooked' => 2]]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame('confirmed', $data['status']);
        self::assertSame('10.00', $data['pricePerSeat']);
        self::assertSame('20.00', $data['totalPrice']);
        self::assertSame('Emma', $data['passenger']['firstName']);
        self::assertSame($trip['@id'], $data['trip']['@id']);

        $updated = $this->api('GET', $trip['@id'], self::EMMA)->toArray();
        self::assertSame(1, $updated['seatsAvailable']);
        self::assertSame('published', $updated['status']);
    }

    public function testTheClientCannotChoosePriceNorPassenger(): void
    {
        $trip = $this->caenTrip(self::EMMA);

        $response = $this->api('POST', '/api/bookings', self::EMMA, ['json' => [
            'trip' => $trip['@id'],
            'seatsBooked' => 1,
            'pricePerSeat' => '0.01',
            'totalPrice' => '0.01',
            'status' => 'completed',
        ]]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame('10.00', $data['pricePerSeat']);
        self::assertSame('10.00', $data['totalPrice']);
        self::assertSame('confirmed', $data['status']);
    }

    public function testBookingTheLastSeatsMakesTheTripFull(): void
    {
        $trip = $this->parisTrip(self::EMMA);

        $this->assertStatus(201, $this->api('POST', '/api/bookings', self::EMMA, [
            'json' => ['trip' => $trip['@id'], 'seatsBooked' => 2],
        ]));

        $updated = $this->api('GET', $trip['@id'], self::EMMA)->toArray();
        self::assertSame('full', $updated['status']);
        self::assertSame(0, $updated['seatsAvailable']);

        // Plus aucune réservation possible sur un trajet complet.
        $response = $this->api('POST', '/api/bookings', self::DAVID, [
            'json' => ['trip' => $trip['@id'], 'seatsBooked' => 1],
        ]);
        $this->assertStatus(422, $response);
        self::assertStringContainsString('complet', $response->getContent(false));
    }

    public function testOverbookingIsRejected(): void
    {
        $trip = $this->parisTrip(self::DAVID);

        $response = $this->api('POST', '/api/bookings', self::DAVID, [
            'json' => ['trip' => $trip['@id'], 'seatsBooked' => 3],
        ]);

        $this->assertStatus(422, $response);
        self::assertStringContainsString('Il ne reste que 2 place', $response->getContent(false));
    }

    public function testADriverCannotBookHisOwnTrip(): void
    {
        $trip = $this->parisTrip(self::ALICE);

        $response = $this->api('POST', '/api/bookings', self::ALICE, ['json' => ['trip' => $trip['@id'], 'seatsBooked' => 1]]);

        $this->assertStatus(422, $response);
    }

    public function testAPassengerCannotBookTheSameTripTwice(): void
    {
        $trip = $this->parisTrip(self::CLAIRE);

        $response = $this->api('POST', '/api/bookings', self::CLAIRE, ['json' => ['trip' => $trip['@id'], 'seatsBooked' => 1]]);

        $this->assertStatus(422, $response);
    }

    public function testFullCancelledAndInProgressTripsCannotBeBooked(): void
    {
        $full = $this->findMember('/api/trips', self::EMMA, ['destination' => 'Le Havre']);
        $this->assertStatus(422, $this->api('POST', '/api/bookings', self::EMMA, [
            'json' => ['trip' => $full['@id'], 'seatsBooked' => 1],
        ]));

        // Seuls l'admin et le conducteur voient ces trajets.
        foreach (['cancelled', 'in_progress'] as $status) {
            $trip = $this->findMember('/api/trips', self::ADMIN, ['status' => $status]);
            $this->assertStatus(422, $this->api('POST', '/api/bookings', self::ADMIN, [
                'json' => ['trip' => $trip['@id'], 'seatsBooked' => 1],
            ]));
        }
    }

    public function testSeatsMustBePositive(): void
    {
        $trip = $this->caenTrip(self::EMMA);

        $this->assertStatus(422, $this->api('POST', '/api/bookings', self::EMMA, [
            'json' => ['trip' => $trip['@id'], 'seatsBooked' => 0],
        ]));
    }

    public function testBookingNotifiesThePassengerAndTheDriver(): void
    {
        $trip = $this->caenTrip(self::EMMA);
        self::assertSame(0, $this->countNotifications(self::BOB, 'booking_confirmed'));
        self::assertSame(0, $this->countNotifications(self::EMMA, 'booking_confirmed'));

        $this->assertStatus(201, $this->api('POST', '/api/bookings', self::EMMA, [
            'json' => ['trip' => $trip['@id'], 'seatsBooked' => 1],
        ]));

        self::assertSame(1, $this->countNotifications(self::BOB, 'booking_confirmed'));
        self::assertSame(1, $this->countNotifications(self::EMMA, 'booking_confirmed'));
    }

    public function testAPassengerCanCancelAndFreesTheSeat(): void
    {
        $trip = $this->findMember('/api/trips', self::CLAIRE, ['destination' => 'Le Havre']);
        self::assertSame('full', $trip['status']);
        $booking = $this->findMember('/api/bookings', self::CLAIRE, [
            'trip.@id' => $trip['@id'],
        ]);

        $response = $this->api('PATCH', $booking['@id'], self::CLAIRE, ['json' => ['status' => 'cancelled']]);

        $this->assertStatus(200, $response);
        self::assertSame('cancelled', $response->toArray()['status']);

        $updated = $this->api('GET', $trip['@id'], self::CLAIRE)->toArray();
        self::assertSame('published', $updated['status']);
        self::assertSame(1, $updated['seatsAvailable']);

        // Alice (conductrice) est prévenue de l'annulation
        self::assertSame(1, $this->countNotifications(self::ALICE, 'booking_cancelled'));
    }

    public function testOnlyThePassengerCanCancelHisBooking(): void
    {
        $trip = $this->parisTrip(self::ALICE);
        $booking = $this->findMember('/api/bookings', self::ALICE, [
            'trip.@id' => $trip['@id'],
        ]);

        $response = $this->api('PATCH', $booking['@id'], self::ALICE, ['json' => ['status' => 'cancelled']]);

        $this->assertStatus(403, $response);
    }

    public function testOnlyTheDriverCanCloseABookingOfAnInProgressTrip(): void
    {
        $booking = $this->findMember('/api/bookings', self::EMMA, ['status' => 'confirmed']);

        // La passagère ne peut pas se déclarer « terminée » elle-même.
        $this->assertStatus(403, $this->api('PATCH', $booking['@id'], self::EMMA, ['json' => ['status' => 'completed']]));

        $response = $this->api('PATCH', $booking['@id'], self::BOB, ['json' => ['status' => 'completed']]);
        $this->assertStatus(200, $response);
        self::assertSame('completed', $response->toArray()['status']);

        // Une réservation terminée ne peut plus être annulée.
        $this->assertStatus(422, $this->api('PATCH', $booking['@id'], self::EMMA, ['json' => ['status' => 'cancelled']]));
    }

    public function testStrangersCannotSeeABooking(): void
    {
        $booking = $this->findMember('/api/bookings', self::CLAIRE, ['status' => 'completed']);

        $this->assertStatus(403, $this->api('GET', $booking['@id'], self::EMMA));
        $this->assertStatus(200, $this->api('GET', $booking['@id'], self::CLAIRE));
        $this->assertStatus(200, $this->api('GET', $booking['@id'], self::ALICE));
    }

    /**
     * @return array<string, mixed>
     */
    private function parisTrip(string $as): array
    {
        return $this->findMember('/api/trips', $as, ['departure' => 'Rouen', 'destination' => 'Paris']);
    }

    /**
     * @return array<string, mixed>
     */
    private function caenTrip(string $as): array
    {
        return $this->findMember('/api/trips', $as, ['departure' => 'Caen', 'destination' => 'Rouen']);
    }
}
