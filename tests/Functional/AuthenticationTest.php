<?php

namespace App\Tests\Functional;


use App\DataFixtures\UserFixtures;

final class AuthenticationTest extends AbstractApiTestCase
{
    public function testLoginReturnsAJwt(): void
    {
        $response = $this->client()->request('POST', '/api/auth/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['email' => self::ALICE, 'password' => UserFixtures::PASSWORD],
        ]);

        $this->assertStatus(200, $response);
        self::assertNotEmpty($response->toArray()['token']);
    }

    public function testLoginFailsWithAWrongPassword(): void
    {
        $response = $this->client()->request('POST', '/api/auth/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['email' => self::ALICE, 'password' => 'mauvais-mot-de-passe'],
        ]);

        $this->assertStatus(401, $response);
    }

    public function testABannedAccountCannotLogIn(): void
    {
        $response = $this->client()->request('POST', '/api/auth/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['email' => self::BANNED, 'password' => UserFixtures::PASSWORD],
        ]);

        $this->assertStatus(401, $response);
    }

    public function testTheApiRequiresAuthentication(): void
    {
        $this->assertStatus(401, $this->api('GET', '/api/trips'));
    }

    public function testAnInvalidTokenIsRejected(): void
    {
        $response = $this->client()->request('GET', '/api/trips', ['auth_bearer' => 'not-a-valid-token']);

        $this->assertStatus(401, $response);
    }

    public function testTheDocumentationIsPublic(): void
    {
        $this->assertStatus(200, $this->api('GET', '/api/docs'));
    }

    public function testRegistrationIsPublicAndNeverExposesSensitiveFields(): void
    {
        $response = $this->api('POST', '/api/users', null, ['json' => [
            'firstName' => 'Nouveau',
            'lastName' => 'Venu',
            'email' => 'nouveau@covoit.test',
            'plainPassword' => 'motdepasse123',
            'phoneNumber' => '0699999999',
        ]]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame('Nouveau', $data['firstName']);
        foreach (['password', 'plainPassword', 'roles'] as $hidden) {
            self::assertArrayNotHasKey($hidden, $data);
        }

        // Le nouveau compte peut se connecter.
        $login = $this->client()->request('POST', '/api/auth/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['email' => 'nouveau@covoit.test', 'password' => 'motdepasse123'],
        ]);
        $this->assertStatus(200, $login);
    }

    public function testRegistrationCannotGrantRoles(): void
    {
        $this->api('POST', '/api/users', null, ['json' => [
            'firstName' => 'Pirate',
            'lastName' => 'Test',
            'email' => 'pirate@covoit.test',
            'plainPassword' => 'motdepasse123',
            'roles' => ['ROLE_ADMIN'],
        ]]);

        $token = $this->token('pirate@covoit.test', 'motdepasse123');

        // Un admin pourrait lister les utilisateurs : ce compte ne le peut pas.
        $response = $this->client()->request('GET', '/api/users', ['auth_bearer' => $token]);
        $this->assertStatus(403, $response);
    }

    public function testRegistrationRejectsADuplicateEmail(): void
    {
        $response = $this->api('POST', '/api/users', null, ['json' => [
            'firstName' => 'Doublon',
            'lastName' => 'Test',
            'email' => self::ALICE,
            'plainPassword' => 'motdepasse123',
        ]]);

        $this->assertStatus(422, $response);
    }

    public function testRegistrationRejectsAShortOrMissingPassword(): void
    {
        $payload = ['firstName' => 'Test', 'lastName' => 'Test', 'email' => 'court@covoit.test'];

        $this->assertStatus(422, $this->api('POST', '/api/users', null, ['json' => $payload]));
        $this->assertStatus(422, $this->api('POST', '/api/users', null, ['json' => $payload + ['plainPassword' => 'court']]));
    }

    public function testAUserCanReadHisOwnProfileButNotSomeoneElses(): void
    {
        $aliceIri = $this->findMember('/api/vehicles', self::ALICE, ['licensePlate' => 'AB-123-CD'])['owner'];
        $bobIri = $this->findMember('/api/vehicles', self::BOB, ['licensePlate' => 'IJ-789-KL'])['owner'];

        $own = $this->api('GET', $aliceIri, self::ALICE);
        $this->assertStatus(200, $own);
        self::assertSame(self::ALICE, $own->toArray()['email']);

        $this->assertStatus(403, $this->api('GET', $bobIri, self::ALICE));
    }

    public function testOnlyAnAdminCanListUsers(): void
    {
        $this->assertStatus(403, $this->api('GET', '/api/users', self::CLAIRE));

        $response = $this->api('GET', '/api/users', self::ADMIN);
        $this->assertStatus(200, $response);
        self::assertSame(7, $this->totalItems($response));
    }
}
