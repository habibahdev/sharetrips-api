<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class TripTest extends AbstractApiTestCase
{
    /**
     * Passagers : trajets publiés ou complets. Conducteurs : en plus les leurs, quel que soit le statut.
     * Admin : tout.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function visibleTripsProvider(): iterable
    {
        yield 'passagère' => [self::CLAIRE, 3];
        yield 'passager' => [self::DAVID, 3];
        yield 'conductrice (+ son trajet terminé)' => [self::ALICE, 4];
        yield 'conducteur (+ en cours, annulé)' => [self::BOB, 5];
        yield 'admin' => [self::ADMIN, 6];
    }

    #[DataProvider('visibleTripsProvider')]
    public function testTripListIsFilteredByVisibility(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/trips', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    public function testSearchByDestination(): void
    {
        $response = $this->api('GET', '/api/trips', self::CLAIRE, ['query' => ['destination' => 'pari']]);

        $members = $this->members($response);
        self::assertCount(1, $members);
        self::assertSame('Paris', $members[0]['destination']);
    }

    public function testSearchByDepartureIsOrderedByDate(): void
    {
        $response = $this->api('GET', '/api/trips', self::CLAIRE, [
            'query' => ['departure' => 'rouen', 'order' => ['departureAt' => 'asc']],
        ]);

        self::assertSame(['Le Havre', 'Paris'], array_column($this->members($response), 'destination'));
    }

    public function testPriceRangeFilter(): void
    {
        $response = $this->api('GET', '/api/trips', self::CLAIRE, ['query' => ['pricePerSeat' => ['lte' => '10']]]);

        $destinations = array_column($this->members($response), 'destination');
        sort($destinations);
        self::assertSame(['Le Havre', 'Rouen'], $destinations);
    }

    public function testEmbeddedDriverAndVehicleOnlyExposePublicFields(): void
    {
        $trip = $this->findMember('/api/trips', self::CLAIRE, ['departure' => 'Rouen', 'destination' => 'Paris']);

        self::assertSame('Alice', $trip['driver']['firstName']);
        self::assertArrayHasKey('ratingAverage', $trip['driver']);
        self::assertArrayNotHasKey('email', $trip['driver']);
        self::assertArrayNotHasKey('phoneNumber', $trip['driver']);

        self::assertSame('Clio', $trip['vehicle']['model']);
        self::assertArrayNotHasKey('licensePlate', $trip['vehicle']);

        self::assertSame('published', $trip['status']);
        self::assertSame(2, $trip['seatsAvailable']);
        self::assertSame(['Vernon', 'Mantes-la-Jolie'], array_column($trip['stops'], 'address'));
    }

    public function testADriverCanCreateATripWithStops(): void
    {
        $vehicle = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'AB-123-CD']);

        $response = $this->api('POST', '/api/trips', self::ALICE, ['json' => $this->tripPayload($vehicle['@id'], [
            'stops' => [['address' => 'Dijon', 'position' => 1]],
        ])]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame('published', $data['status']);
        self::assertSame(3, $data['seatsAvailable']);
        self::assertSame('Alice', $data['driver']['firstName']);
        self::assertCount(1, $data['stops']);
    }

    public function testADriverCannotUseSomeoneElsesVehicle(): void
    {
        $bobsVehicle = $this->findMember('/api/vehicles', self::BOB, ['licensePlate' => 'IJ-789-KL']);

        $response = $this->api('POST', '/api/trips', self::ALICE, ['json' => $this->tripPayload($bobsVehicle['@id'])]);

        $this->assertStatus(403, $response);
    }

    public function testAnInactiveVehicleCannotBeUsed(): void
    {
        $inactive = $this->findMember('/api/vehicles', self::BOB, ['licensePlate' => 'MN-012-OP']);

        $response = $this->api('POST', '/api/trips', self::BOB, ['json' => $this->tripPayload($inactive['@id'])]);

        $this->assertStatus(422, $response);
    }

    public function testSeatsCannotExceedTheVehicleCapacity(): void
    {
        $clio = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'AB-123-CD']);

        $response = $this->api('POST', '/api/trips', self::ALICE, [
            'json' => $this->tripPayload($clio['@id'], ['seatsOffered' => 5]),
        ]);

        $this->assertStatus(422, $response);
    }

    public function testTheDepartureMustBeInTheFuture(): void
    {
        $clio = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'AB-123-CD']);

        $response = $this->api('POST', '/api/trips', self::ALICE, ['json' => $this->tripPayload($clio['@id'], [
            'departureAt' => $this->inDays(-1, 8),
            'estimatedArrivalAt' => $this->inDays(-1, 14),
        ])]);

        $this->assertStatus(422, $response);
    }

    public function testAPassengerCannotModifyATrip(): void
    {
        $trip = $this->parisTrip(self::CLAIRE);

        $response = $this->api('PATCH', $trip['@id'], self::CLAIRE, ['json' => ['pricePerSeat' => '1.00']]);

        $this->assertStatus(403, $response);
    }

    public function testInvalidStatusTransitionsAreRejected(): void
    {
        $trip = $this->parisTrip(self::ALICE);

        $this->assertStatus(422, $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['status' => 'completed']]));
        // « full » est réservé au système (il découle des réservations).
        $this->assertStatus(422, $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['status' => 'full']]));
    }

    public function testSeatsOfferedCannotDropBelowTheBookedSeats(): void
    {
        $trip = $this->findMember('/api/trips', self::ALICE, ['destination' => 'Le Havre']);

        $response = $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['seatsOffered' => 1]]);

        $this->assertStatus(422, $response);
    }

    public function testModifyingATripNotifiesItsPassengers(): void
    {
        $trip = $this->parisTrip(self::ALICE);
        self::assertSame(0, $this->countNotifications(self::CLAIRE, 'trip_updated'));

        $this->assertStatus(200, $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['pricePerSeat' => '15.00']]));

        self::assertSame(1, $this->countNotifications(self::CLAIRE, 'trip_updated'));
    }

    public function testCancellingATripCancelsItsBookingsAndNotifiesPassengers(): void
    {
        $trip = $this->parisTrip(self::ALICE);

        $response = $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['status' => 'cancelled']]);

        $this->assertStatus(200, $response);
        self::assertSame('cancelled', $response->toArray()['status']);

        $booking = $this->findMember('/api/bookings', self::CLAIRE, [
            'trip.@id' => $trip['@id'],
        ]);
        self::assertSame('cancelled', $booking['status']);

        $notification = $this->findMember('/api/notifications', self::CLAIRE, ['type' => 'trip_cancelled']);
        self::assertFalse($notification['isRead']);
        self::assertSame('trip', $notification['relatedEntityType']);
    }

    public function testACancelledTripCannotBeModifiedAnymore(): void
    {
        $trip = $this->parisTrip(self::ALICE);
        $this->assertStatus(200, $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['status' => 'cancelled']]));

        $response = $this->api('PATCH', $trip['@id'], self::ALICE, ['json' => ['pricePerSeat' => '9.00']]);

        $this->assertStatus(422, $response);
    }

    /**
     * @return array<string, mixed>
     */
    private function parisTrip(string $as): array
    {
        return $this->findMember('/api/trips', $as, ['departure' => 'Rouen', 'destination' => 'Paris']);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function tripPayload(string $vehicleIri, array $overrides = []): array
    {
        return array_merge([
            'vehicle' => $vehicleIri,
            'departure' => 'Rouen',
            'destination' => 'Lyon',
            'departureAt' => $this->inDays(10, 8),
            'estimatedArrivalAt' => $this->inDays(10, 14),
            'pricePerSeat' => '25.00',
            'seatsOffered' => 3,
        ], $overrides);
    }
}
