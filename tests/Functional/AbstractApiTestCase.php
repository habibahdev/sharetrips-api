<?php

namespace App\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use PHPUnit\Framework\Assert;
use Symfony\Contracts\HttpClient\ResponseInterface;
use App\DataFixtures\UserFixtures;

abstract class AbstractApiTestCase extends ApiTestCase
{
    public const ADMIN = 'admin@apiplatform.test';
    public const ALICE = 'alice@apiplatform.test';
    public const BOB = 'bob@apiplatform.test';
    public const CLAIRE = 'claire@apiplatform.test';
    public const DAVID = 'david@apiplatform.test';
    public const EMMA = 'emma@apiplatform.test';
    public const BANNED = 'banned@apiplatform.test';

    /** @var array<string, string> jetons JWT déjà obtenus, par email */
    private static array $tokens = [];

    private ?Client $apiClient = null;


    protected function client(): Client
    {
        return $this->apiClient ??= static::createClient();
    }

    /**
     * Envoie une requête, authentifiée en tant que l'utilisateur $as (ou anonyme si null).
     *
     * @param array<string, mixed> $options options du client HTTP (json, query, headers...)
     */
    protected function api(string $method, string $url, ?string $as = null, array $options = []): ResponseInterface
    {
        $headers = $options['headers'] ?? [];
        if (\in_array($method, ['POST', 'PUT'], true) && isset($options['json'])) {
            $headers['Content-Type'] ??= 'application/ld+json';
        }
        if ('PATCH' === $method) {
            $headers['Content-Type'] ??= 'application/merge-patch+json';
        }
        $options['headers'] = $headers;

        if (null !== $as) {
            $options['auth_bearer'] = $this->token($as);
        }

        return $this->client()->request($method, $url, $options);
    }

    protected function token(string $email, string $password = UserFixtures::PASSWORD): string
    {
        return self::$tokens[$email] ??= $this->login($email, $password);
    }

    private function login(string $email, string $password): string
    {
        $response = $this->client()->request('POST', '/api/auth/login', [
            // json_login de Symfony exige du JSON « simple », pas du JSON-LD.
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['email' => $email, 'password' => $password],
        ]);
        $this->assertStatus(200, $response);

        return $response->toArray()['token'];
    }

    protected function assertStatus(int $expected, ResponseInterface $response): void
    {
        Assert::assertSame(
            $expected,
            $response->getStatusCode(),
            sprintf("Statut HTTP inattendu. Corps de la réponse :\n%s", $response->getContent(false)),
        );
    }

    /**
     * Éléments d'une collection, quel que soit le format Hydra configuré.
     *
     * @return list<array<string, mixed>>
     */
    protected function members(ResponseInterface $response): array
    {
        $data = $response->toArray();

        return $data['member'] ?? $data['hydra:member'] ?? $data;
    }

    protected function totalItems(ResponseInterface $response): int
    {
        $data = $response->toArray();

        return (int) ($data['totalItems'] ?? $data['hydra:totalItems'] ?? \count($this->members($response)));
    }

    /**
     * Premier élément de la collection dont les champs correspondent aux critères.
     * Évite de dépendre des identifiants générés par la base.
     *
     * @param array<string, mixed> $criteria
     *
     * @return array<string, mixed>
     */
    protected function findMember(string $url, string $as, array $criteria): array
    {
        foreach ($this->members($this->api('GET', $url, $as)) as $member) {
            $matches = true;

            foreach ($criteria as $path => $expected) {
                if ($this->resolveMemberField($member, $path) != $expected) {
                    $matches = false;
                    break;
                }
            }

            if ($matches) {
                return $member;
            }
        }

        Assert::fail(sprintf(
            'Aucun élément de %s (vu par %s) ne correspond à %s.',
            $url,
            $as,
            json_encode($criteria, \JSON_UNESCAPED_UNICODE),
        ));
    }

    /**
     * Résout un chemin de propriété, y compris les propriétés imbriquées.
     */
    private function resolveMemberField(array $member, string $path): mixed
    {
        $value = $member;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    /** Nombre de notifications d'un utilisateur, éventuellement filtrées par type. */
    protected function countNotifications(string $as, ?string $type = null): int
    {
        $options = null === $type ? [] : ['query' => ['type' => $type]];

        return $this->totalItems($this->api('GET', '/api/notifications', $as, $options));
    }

    /** Date ISO 8601 à $days jours d'aujourd'hui (négatif = passé) et à l'heure donnée. */
    protected function inDays(int $days, int $hour = 8): string
    {
        return (new \DateTimeImmutable(sprintf('%+d days %02d:00', $days, $hour)))->format(\DATE_ATOM);
    }

    /** IRI d'un utilisateur, retrouvée via l'admin (qui voit tous les comptes). */
    protected function userIri(string $email): string
    {
        return $this->findMember('/api/users', self::ADMIN, ['email' => $email])['@id'];
    }

    /**
     * Trajet vu par l'utilisateur $as, retrouvé par son départ et sa destination.
     *
     * @return array<string, mixed>
     */
    protected function tripBetween(string $as, string $departure, string $destination): array
    {
        return $this->findMember('/api/trips', $as, ['departure' => $departure, 'destination' => $destination]);
    }
}
