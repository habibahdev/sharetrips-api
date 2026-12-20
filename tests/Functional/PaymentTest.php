<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class PaymentTest extends AbstractApiTestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function visiblePaymentsProvider(): iterable
    {
        yield 'Claire' => [self::CLAIRE, 2];
        yield 'David' => [self::DAVID, 1];
        yield 'Emma' => [self::EMMA, 1];
        yield 'Alice (conductrice)' => [self::ALICE, 3];
        yield 'Bob (conducteur)' => [self::BOB, 1];
        yield 'admin' => [self::ADMIN, 4];
    }

    #[DataProvider('visiblePaymentsProvider')]
    public function testPaymentListIsFilteredByVisibility(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/payments', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    public function testAPassengerCanPayInCashAndTheAmountComesFromTheBooking(): void
    {
        $booking = $this->bookingOn(self::CLAIRE, 'Rouen', 'Le Havre');

        $response = $this->api('POST', '/api/payments', self::CLAIRE, ['json' => [
            'booking' => $booking['@id'],
            'method' => 'cash',
            'amount' => '0.01',
            'status' => 'succeeded',
        ]]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame('pending', $data['status']);
        self::assertSame('8.00', $data['amount']);
        self::assertSame('EUR', $data['currency']);
        self::assertSame('cash', $data['method']);
        self::assertNull($data['confirmedBy'] ?? null);
        self::assertNull($data['paidAt'] ?? null);
    }

    public function testOnlyThePassengerCanCreateThePayment(): void
    {
        $booking = $this->bookingOn(self::CLAIRE, 'Rouen', 'Le Havre');

        $response = $this->api('POST', '/api/payments', self::ALICE, [
            'json' => ['booking' => $booking['@id'], 'method' => 'cash'],
        ]);

        $this->assertStatus(403, $response);
    }

    public function testOnlyOnePaymentCanBeActivePerBooking(): void
    {
        // La réservation de Claire sur Rouen → Paris a déjà un paiement en attente.
        $booking = $this->bookingOn(self::CLAIRE, 'Rouen', 'Paris');

        $response = $this->api('POST', '/api/payments', self::CLAIRE, [
            'json' => ['booking' => $booking['@id'], 'method' => 'card'],
        ]);

        $this->assertStatus(422, $response);
    }

    public function testAPaymentCanBeRetriedAfterACancellation(): void
    {
        $pending = $this->findMember('/api/payments', self::CLAIRE, ['status' => 'pending']);
        $this->assertStatus(200, $this->api('PATCH', $pending['@id'], self::CLAIRE, ['json' => ['status' => 'cancelled']]));

        $booking = $this->bookingOn(self::CLAIRE, 'Rouen', 'Paris');
        $response = $this->api('POST', '/api/payments', self::CLAIRE, [
            'json' => ['booking' => $booking['@id'], 'method' => 'cash'],
        ]);

        $this->assertStatus(201, $response);
    }

    public function testCancelledAndNoShowBookingsCannotBePaid(): void
    {
        foreach (['cancelled', 'no_show'] as $status) {
            $booking = $this->findMember('/api/bookings', self::DAVID, ['status' => $status]);

            $response = $this->api('POST', '/api/payments', self::DAVID, [
                'json' => ['booking' => $booking['@id'], 'method' => 'cash'],
            ]);

            $this->assertStatus(422, $response);
        }
    }

    public function testTheDriverConfirmsACashPayment(): void
    {
        $pending = $this->findMember('/api/payments', self::ALICE, ['status' => 'pending', 'method' => 'cash']);
        $claireBefore = $this->countNotifications(self::CLAIRE, 'payment_confirmed');
        $aliceBefore = $this->countNotifications(self::ALICE, 'payment_confirmed');

        $response = $this->api('PATCH', $pending['@id'], self::ALICE, ['json' => ['status' => 'succeeded']]);

        $this->assertStatus(200, $response);
        $data = $response->toArray();
        self::assertSame('succeeded', $data['status']);
        self::assertNotNull($data['paidAt']);
        self::assertSame('Alice', $data['confirmedBy']['firstName']);

        // La passagère est prévenue ; celle qui confirme ne l'est pas.
        self::assertSame($claireBefore + 1, $this->countNotifications(self::CLAIRE, 'payment_confirmed'));
        self::assertSame($aliceBefore, $this->countNotifications(self::ALICE, 'payment_confirmed'));
    }

    public function testThePassengerCannotConfirmHisOwnPayment(): void
    {
        $pending = $this->findMember('/api/payments', self::CLAIRE, ['status' => 'pending']);

        $this->assertStatus(403, $this->api('PATCH', $pending['@id'], self::CLAIRE, ['json' => ['status' => 'succeeded']]));
    }

    public function testOnlyThePassengerOrAnAdminCanCancelAPayment(): void
    {
        $pending = $this->findMember('/api/payments', self::ALICE, ['status' => 'pending', 'method' => 'cash']);

        $this->assertStatus(403, $this->api('PATCH', $pending['@id'], self::ALICE, ['json' => ['status' => 'cancelled']]));
        $this->assertStatus(200, $this->api('PATCH', $pending['@id'], self::ADMIN, ['json' => ['status' => 'cancelled']]));
    }

    public function testACardPaymentIsConfirmedByAnAdminOnly(): void
    {
        $card = $this->findMember('/api/payments', self::ALICE, ['status' => 'pending', 'method' => 'card']);

        // Le conducteur ne peut confirmer que les paiements en espèces.
        $this->assertStatus(403, $this->api('PATCH', $card['@id'], self::ALICE, ['json' => ['status' => 'succeeded']]));

        $davidBefore = $this->countNotifications(self::DAVID, 'payment_confirmed');
        $aliceBefore = $this->countNotifications(self::ALICE, 'payment_confirmed');

        $response = $this->api('PATCH', $card['@id'], self::ADMIN, ['json' => ['status' => 'succeeded']]);

        $this->assertStatus(200, $response);
        self::assertSame('Admin', $response->toArray()['confirmedBy']['firstName']);
        // L'admin confirme : le passager et le conducteur sont tous deux prévenus.
        self::assertSame($davidBefore + 1, $this->countNotifications(self::DAVID, 'payment_confirmed'));
        self::assertSame($aliceBefore + 1, $this->countNotifications(self::ALICE, 'payment_confirmed'));
    }

    public function testFinalStatusesCannotBeReverted(): void
    {
        $succeeded = $this->findMember('/api/payments', self::ALICE, ['status' => 'succeeded']);

        $this->assertStatus(422, $this->api('PATCH', $succeeded['@id'], self::ALICE, ['json' => ['status' => 'failed']]));
        $this->assertStatus(422, $this->api('PATCH', $succeeded['@id'], self::ALICE, ['json' => ['status' => 'pending']]));
    }

    public function testOnlyAnAdminCanRefund(): void
    {
        $succeeded = $this->findMember('/api/payments', self::ALICE, ['status' => 'succeeded']);

        $this->assertStatus(403, $this->api('PATCH', $succeeded['@id'], self::ALICE, ['json' => ['status' => 'refunded']]));

        $response = $this->api('PATCH', $succeeded['@id'], self::ADMIN, ['json' => ['status' => 'refunded']]);
        $this->assertStatus(200, $response);
        self::assertSame('refunded', $response->toArray()['status']);

        // Un remboursement est définitif.
        $this->assertStatus(422, $this->api('PATCH', $succeeded['@id'], self::ADMIN, ['json' => ['status' => 'succeeded']]));
    }

    public function testStrangersCannotSeeAPayment(): void
    {
        $payment = $this->findMember('/api/payments', self::CLAIRE, ['status' => 'pending']);

        $this->assertStatus(403, $this->api('GET', $payment['@id'], self::EMMA));
        $this->assertStatus(200, $this->api('GET', $payment['@id'], self::CLAIRE));
        $this->assertStatus(200, $this->api('GET', $payment['@id'], self::ALICE));
    }

    /**
     * @return array<string, mixed>
     */
    private function bookingOn(string $as, string $departure, string $destination): array
    {
        $trip = $this->tripBetween($as, $departure, $destination);

        return $this->findMember('/api/bookings', $as, ['trip.@id' => $trip['@id']]);
    }
}
