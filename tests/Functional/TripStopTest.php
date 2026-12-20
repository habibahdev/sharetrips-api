<?php

namespace App\Tests\Functional;

final class TripStopTest extends AbstractApiTestCase
{
    public function testStopsAreListedByPosition(): void
    {
        $trip = $this->tripBetween(self::CLAIRE, 'Rouen', 'Paris');

        $response = $this->api('GET', $trip['@id'].'/stops', self::CLAIRE);

        $this->assertStatus(200, $response);
        self::assertSame(['Vernon', 'Mantes-la-Jolie'], array_column($this->members($response), 'address'));

        $item = $this->api('GET', $this->members($response)[0]['@id'], self::CLAIRE);
        $this->assertStatus(200, $item);
        self::assertSame('Vernon', $item->toArray()['address']);
    }

    public function testTheDriverAddsStopsAtTheEndAndPassengersAreNotifiedOnce(): void
    {
        $trip = $this->tripBetween(self::ALICE, 'Rouen', 'Paris');
        $before = $this->countNotifications(self::CLAIRE, 'trip_updated');

        $first = $this->api('POST', $trip['@id'].'/stops', self::ALICE, ['json' => ['address' => 'Évreux']]);
        $second = $this->api('POST', $trip['@id'].'/stops', self::ALICE, ['json' => ['address' => 'Gisors']]);

        $this->assertStatus(201, $first);
        $this->assertStatus(201, $second);
        self::assertSame(3, $first->toArray()['position']);
        self::assertSame(4, $second->toArray()['position']);

        // Deux modifications, une seule notification non lue par passager.
        self::assertSame($before + 1, $this->countNotifications(self::CLAIRE, 'trip_updated'));

        $stops = $this->members($this->api('GET', $trip['@id'].'/stops', self::ALICE));
        self::assertSame(['Vernon', 'Mantes-la-Jolie', 'Évreux', 'Gisors'], array_column($stops, 'address'));
        $tripResponse = $this->api('GET', $trip['@id'], self::ALICE)->toArray();
        self::assertCount(4, $this->api('GET', $trip['@id'], self::ALICE)->toArray()['stops']);
    }

    public function testAStopTimeMustBeWithinTheTripWindow(): void
    {
        $trip = $this->tripBetween(self::ALICE, 'Rouen', 'Paris');
        $departure = new \DateTimeImmutable($trip['departureAt']);
        $arrival = new \DateTimeImmutable($trip['estimatedArrivalAt']);

        $tooEarly = $departure->modify('-1 hour')->format(\DATE_ATOM);
        $tooLate = $arrival->modify('+1 hour')->format(\DATE_ATOM);
        $valid = $departure->modify('+30 minutes')->format(\DATE_ATOM);

        foreach ([$tooEarly, $tooLate] as $eta) {
            $this->assertStatus(422, $this->api('POST', $trip['@id'].'/stops', self::ALICE, [
                'json' => ['address' => 'Hors créneau', 'estimatedArrivalAt' => $eta],
            ]));
        }
        $this->assertStatus(201, $this->api('POST', $trip['@id'].'/stops', self::ALICE, [
            'json' => ['address' => 'Dans le créneau', 'estimatedArrivalAt' => $valid],
        ]));
    }

    public function testOnlyTheDriverCanEditStops(): void
    {
        $trip = $this->tripBetween(self::CLAIRE, 'Rouen', 'Paris');
        $stop = $this->members($this->api('GET', $trip['@id'].'/stops', self::CLAIRE))[0];

        $this->assertStatus(403, $this->api('POST', $trip['@id'].'/stops', self::CLAIRE, ['json' => ['address' => 'Intrus']]));
        $this->assertStatus(403, $this->api('PATCH', $stop['@id'], self::CLAIRE, ['json' => ['position' => 9]]));
        $this->assertStatus(403, $this->api('DELETE', $stop['@id'], self::CLAIRE));
    }

    public function testTheDriverCanMoveAndDeleteAStop(): void
    {
        $trip = $this->tripBetween(self::ALICE, 'Rouen', 'Paris');
        $stops = $this->members($this->api('GET', $trip['@id'].'/stops', self::ALICE));
        [$vernon, $mantes] = $stops;

        $moved = $this->api('PATCH', $vernon['@id'], self::ALICE, ['json' => ['position' => 5]]);
        $this->assertStatus(200, $moved);
        self::assertSame(5, $moved->toArray()['position']);

        $ordered = $this->members($this->api('GET', $trip['@id'].'/stops', self::ALICE));
        self::assertSame(['Mantes-la-Jolie', 'Vernon'], array_column($ordered, 'address'));

        $this->assertStatus(204, $this->api('DELETE', $mantes['@id'], self::ALICE));
        $remaining = $this->members($this->api('GET', $trip['@id'].'/stops', self::ALICE));
        self::assertSame(['Vernon'], array_column($remaining, 'address'));
    }

    public function testStopsOfAClosedTripAreFrozen(): void
    {
        $completed = $this->tripBetween(self::ALICE, 'Paris', 'Rouen');
        $this->assertStatus(422, $this->api('POST', $completed['@id'].'/stops', self::ALICE, ['json' => ['address' => 'Trop tard']]));

        $cancelled = $this->tripBetween(self::BOB, 'Rouen', 'Caen');
        $this->assertStatus(422, $this->api('POST', $cancelled['@id'].'/stops', self::BOB, ['json' => ['address' => 'Trop tard']]));
    }

    public function testATripCannotHaveMoreThanTenStops(): void
    {
        $trip = $this->tripBetween(self::ALICE, 'Rouen', 'Paris');

        // Le trajet en compte déjà 2 : on en ajoute 8 pour atteindre la limite.
        for ($i = 1; $i <= 8; ++$i) {
            $this->assertStatus(201, $this->api('POST', $trip['@id'].'/stops', self::ALICE, [
                'json' => ['address' => 'Arrêt '.$i],
            ]));
        }

        $this->assertStatus(422, $this->api('POST', $trip['@id'].'/stops', self::ALICE, ['json' => ['address' => 'Arrêt de trop']]));
    }

    public function testUnknownTripsAndMismatchedUrlsReturn404(): void
    {
        $this->assertStatus(404, $this->api('POST', '/api/trips/999999/stops', self::ALICE, ['json' => ['address' => 'Nulle part']]));

        $paris = $this->tripBetween(self::CLAIRE, 'Rouen', 'Paris');
        $caen = $this->tripBetween(self::CLAIRE, 'Caen', 'Rouen');
        $parisStop = $this->members($this->api('GET', $paris['@id'].'/stops', self::CLAIRE))[0];

        // Un arrêt du trajet de Paris n'existe pas sous l'URL du trajet de Caen.
        $this->assertStatus(404, $this->api('GET', $caen['@id'].'/stops/'.basename($parisStop['@id']), self::CLAIRE));
    }
}
