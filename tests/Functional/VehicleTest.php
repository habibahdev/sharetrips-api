<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class VehicleTest extends AbstractApiTestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function visibleVehiclesProvider(): iterable
    {
        yield 'Alice' => [self::ALICE, 2];
        yield 'Bob' => [self::BOB, 2];
        yield 'Claire (aucun)' => [self::CLAIRE, 0];
        yield 'admin' => [self::ADMIN, 4];
    }

    #[DataProvider('visibleVehiclesProvider')]
    public function testVehicleListIsLimitedToTheOwner(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/vehicles', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    public function testTheOwnerIsTheAuthenticatedUser(): void
    {
        $response = $this->api('POST', '/api/vehicles', self::CLAIRE, ['json' => $this->payload([
            // Ignoré : le propriétaire est toujours l'utilisateur connecté.
            'owner' => $this->userIri(self::ALICE),
        ])]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame($this->userIri(self::CLAIRE), $data['owner']);
        self::assertTrue($data['isActive']);
        self::assertSame('ZZ-999-ZZ', $data['licensePlate']);
    }

    public function testTheLicensePlateMustBeUnique(): void
    {
        $response = $this->api('POST', '/api/vehicles', self::CLAIRE, [
            'json' => $this->payload(['licensePlate' => 'AB-123-CD']),
        ]);

        $this->assertStatus(422, $response);
    }

    public function testInvalidVehiclesAreRejected(): void
    {
        foreach ([['seats' => 0], ['seats' => 9], ['brand' => '']] as $override) {
            $response = $this->api('POST', '/api/vehicles', self::CLAIRE, ['json' => $this->payload($override)]);

            $this->assertStatus(422, $response);
        }
    }

    public function testTheOwnerCanDeactivateHisVehicle(): void
    {
        $van = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'EF-456-GH']);

        $response = $this->api('PATCH', $van['@id'], self::ALICE, ['json' => ['isActive' => false]]);

        $this->assertStatus(200, $response);
        self::assertFalse($response->toArray()['isActive']);
    }

    public function testTheOwnerCannotBeChanged(): void
    {
        $van = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'EF-456-GH']);

        $response = $this->api('PATCH', $van['@id'], self::ALICE, [
            'json' => ['owner' => $this->userIri(self::BOB), 'color' => 'noir'],
        ]);

        $this->assertStatus(200, $response);
        self::assertSame($this->userIri(self::ALICE), $response->toArray()['owner']);
        self::assertSame('noir', $response->toArray()['color']);
    }

    public function testOthersCannotReadNorModifyAVehicle(): void
    {
        $van = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'EF-456-GH']);

        $this->assertStatus(403, $this->api('GET', $van['@id'], self::BOB));
        $this->assertStatus(403, $this->api('PATCH', $van['@id'], self::BOB, ['json' => ['isActive' => false]]));
        $this->assertStatus(200, $this->api('GET', $van['@id'], self::ADMIN));
    }

    public function testAVehicleCannotBeDeleted(): void
    {
        $van = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'EF-456-GH']);

        $this->assertStatus(405, $this->api('DELETE', $van['@id'], self::ALICE));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'brand' => 'Toyota',
            'model' => 'Yaris',
            'licensePlate' => 'ZZ-999-ZZ',
            'color' => 'vert',
            'type' => 'Car',
            'seats' => 4,
        ], $overrides);
    }
}
