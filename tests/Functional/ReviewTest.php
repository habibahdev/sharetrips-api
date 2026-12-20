<?php

namespace App\Tests\Functional;

final class ReviewTest extends AbstractApiTestCase
{
    public function testReviewsAreReadableByAnyAuthenticatedUser(): void
    {
        $response = $this->api('GET', '/api/reviews', self::EMMA);

        $this->assertStatus(200, $response);
        self::assertSame(1, $this->totalItems($response));
    }

    public function testReviewsReceivedByAUserAreListedOnTheUserSubresource(): void
    {
        $aliceIri = $this->userIri(self::ALICE);

        $response = $this->api('GET', $aliceIri.'/reviews', self::CLAIRE);

        $this->assertStatus(200, $response);
        $reviews = $this->members($response);

        self::assertCount(1, $reviews);
        self::assertSame(5, $reviews[0]['rating']);
        self::assertSame('Claire', $reviews[0]['author']['firstName']);
        self::assertSame('Alice', $reviews[0]['reviewedUser']['firstName']);
    }

    public function testAverageRatingIsExposedOnPublicProfiles(): void
    {
        $driver = $this->tripBetween(self::EMMA, 'Rouen', 'Paris')['driver'];

        self::assertSame('5.00', $driver['ratingAverage']);
        self::assertSame(1, $driver['ratingCount']);
    }

    public function testAPassengerCanReviewTheDriverOfACompletedBooking(): void
    {
        $booking = $this->emmaCompletedBooking();

        $response = $this->api('POST', '/api/reviews', self::EMMA, [
            'json' => [
                'booking' => $booking['@id'],
                'rating' => 4,
                'comment' => 'Bon trajet, conducteur sympa.',
                // Ces deux champs sont déduits par le serveur.
                'author' => $this->userIri(self::ALICE),
                'reviewedUser' => $this->userIri(self::CLAIRE),
            ],
        ]);

        $this->assertStatus(201, $response);

        $data = $response->toArray();

        self::assertSame('Emma', $data['author']['firstName']);
        self::assertSame('Bob', $data['reviewedUser']['firstName']);
        self::assertSame(4, $data['rating']);

        $driver = $this->tripBetween(self::EMMA, 'Caen', 'Rouen')['driver'];

        self::assertSame('4.00', $driver['ratingAverage']);
        self::assertSame(1, $driver['ratingCount']);
        self::assertSame(1, $this->countNotifications(self::BOB, 'new_review'));

        // Un seul avis par auteur et par réservation.
        $duplicate = $this->api('POST', '/api/reviews', self::EMMA, [
            'json' => [
                'booking' => $booking['@id'],
                'rating' => 5,
            ],
        ]);

        $this->assertStatus(422, $duplicate);
    }

    public function testADriverCannotReviewAPassenger(): void
    {
        // La réservation terminée de Claire est associée au conducteur Alice.
        $booking = $this->findMember(
            '/api/bookings',
            self::CLAIRE,
            ['status' => 'completed']
        );

        $response = $this->api('POST', '/api/reviews', self::ALICE, [
            'json' => [
                'booking' => $booking['@id'],
                'rating' => 5,
            ],
        ]);

        $this->assertStatus(403, $response);
    }

    public function testOnlyACompletedBookingCanBeReviewed(): void
    {
        $confirmed = $this->findMember(
            '/api/bookings',
            self::CLAIRE,
            ['status' => 'confirmed']
        );

        $response = $this->api('POST', '/api/reviews', self::CLAIRE, [
            'json' => [
                'booking' => $confirmed['@id'],
                'rating' => 5,
            ],
        ]);

        $this->assertStatus(422, $response);
    }

    public function testOutsidersCannotReviewABooking(): void
    {
        $completed = $this->findMember(
            '/api/bookings',
            self::CLAIRE,
            ['status' => 'completed']
        );

        $response = $this->api('POST', '/api/reviews', self::EMMA, [
            'json' => [
                'booking' => $completed['@id'],
                'rating' => 1,
            ],
        ]);

        $this->assertStatus(403, $response);
    }

    public function testOnlyThePassengerCanReviewAnAlreadyReviewedBooking(): void
    {
        $completed = $this->findMember(
            '/api/bookings',
            self::CLAIRE,
            ['status' => 'completed']
        );

        // Claire a déjà évalué cette réservation.
        $duplicate = $this->api('POST', '/api/reviews', self::CLAIRE, [
            'json' => [
                'booking' => $completed['@id'],
                'rating' => 3,
            ],
        ]);

        $this->assertStatus(422, $duplicate);

        // Alice est le conducteur : elle ne peut pas déposer d'avis.
        $driverAttempt = $this->api('POST', '/api/reviews', self::ALICE, [
            'json' => [
                'booking' => $completed['@id'],
                'rating' => 3,
            ],
        ]);

        $this->assertStatus(403, $driverAttempt);
    }

    public function testRatingMustBeBetweenOneAndFive(): void
    {
        $booking = $this->emmaCompletedBooking();

        foreach ([['rating' => 0], ['rating' => 6], []] as $invalid) {
            $response = $this->api('POST', '/api/reviews', self::EMMA, [
                'json' => ['booking' => $booking['@id']] + $invalid,
            ]);

            $this->assertStatus(422, $response);
        }
    }

    public function testOnlyTheAuthorCanEditAReviewAndTheAverageFollows(): void
    {
        $review = $this->findMember(
            '/api/reviews',
            self::CLAIRE,
            ['rating' => 5]
        );

        // Alice ne peut pas modifier l'avis écrit par Claire.
        $this->assertStatus(
            403,
            $this->api('PATCH', $review['@id'], self::ALICE, [
                'json' => ['rating' => 1],
            ])
        );

        // Claire peut modifier son propre avis.
        $response = $this->api('PATCH', $review['@id'], self::CLAIRE, [
            'json' => [
                'rating' => 3,
                'comment' => 'Finalement correct.',
            ],
        ]);

        $this->assertStatus(200, $response);

        self::assertSame(3, $response->toArray()['rating']);

        $driver = $this->tripBetween(self::EMMA, 'Rouen', 'Paris')['driver'];

        self::assertSame('3.00', $driver['ratingAverage']);
    }

    /**
     * Le conducteur (Bob) termine la réservation d'Emma sur le trajet en cours.
     *
     * @return array<string, mixed>
     */
    private function emmaCompletedBooking(): array
    {
        $booking = $this->findMember(
            '/api/bookings',
            self::EMMA,
            ['status' => 'confirmed']
        );

        $this->assertStatus(
            200,
            $this->api('PATCH', $booking['@id'], self::BOB, [
                'json' => ['status' => 'completed'],
            ])
        );

        return $booking;
    }
}
