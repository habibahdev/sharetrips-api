<?php

namespace App\Tests\Behat;

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class ApiContext implements Context
{
    private const PASSWORD = 'password';
    private const ANONYMOUS = 'un visiteur';
    private HttpClientInterface $http;
    private array $tokens = [];
    private array $variables = [];
    private ?int $statusCode = null;
    private string $body = ' ';
    private mixed $json = null;

    public function __construct()
    {
        $this->http = HttpClient::create([
            'base_uri' => getenv('BASE_URL') ?: 'http://127.0.0.1:8000',
            'max_redirects' => 0,
            'timeout' => 30
        ]);
    }

    /** Quand "alice@apiplatform.test" envoie une requête GET sur "/api/trips" */
    #[When('/^(un visiteur|"[^"]+") envoie une requête (GET|POST|PUT|PATCH|DELETE) sur "([^"]+)"$/')]
    public function sendRequest(string $actor, string $method, string $url): void
    {
        $this->request($actor, $method, $url, null);
    }

    /** Quand "alice@apiplatform.test" envoie une requête POST sur "/api/trips" avec le corps : (JSON en bloc de texte) */
    #[When('/^(un visiteur|"[^"]+") envoie une requête (GET|POST|PUT|PATCH|DELETE) sur "([^"]+)" avec le corps :$/')]
    public function sendRequestWithBody(string $actor, string $method, string $url, PyStringNode $body): void
    {
        $this->request($actor, $method, $url, $body->getRaw());
    }

    /** Quand "bob@apiplatform.test" se connecte avec le mot de passe "password" */
    #[When('/^"([^"]+)" se connecte avec le mot de passe "([^"]*)"$/')]
    public function logIn(string $email, string $password): void
    {
        $response = $this->http->request('POST', '/api/auth/login', [
            'headers' => ['Accept' => 'application/json'],
            'json' => ['email' => $email, 'password' => $password]
        ]);
        $this->store($response);
        if (200 === $this->statusCode && \is_array($this->json) && isset($this->json['token'])) {
            $this->tokens[$email] = (string) $this->json['token'];
        }
    }

    /** Et je mémorise la valeur de "@id" comme "réservation" (chemin dans la dernière réponse, séparé par des points) */
    #[When('/^je mémorise la valeur de "([^"]+)" comme "([^"]+)"$/')]
    public function rememberValue(string $path, string $name): void
    {
        [$found, $value] = $this->resolve($path);
        $this->assertTrue($found, sprintf('Le champ « %s » est absent. Réponse : %s', $path, $this->body));
        $this->assertIsString($value, sprintf('Le champ « %s » n\'est pas une chaîne.', $path));
        $this->variables[$name] = $value;
    }

    /**
     * Et je mémorise comme "paris" l'élément de la liste qui correspond à :
     *   | departure | Rouen |
     * Retrouve, dans la liste reçue, l'élément dont TOUS les champs listés ont la valeur indiquée, et mémorise son @id.
     */
    #[When('/^je mémorise comme "([^"]+)" l\'élément de la liste qui correspond à :$/')]
    public function rememberMatchingMember(string $name, TableNode $criteria): void
    {
        $expected = [];
        foreach ($criteria->getRowsHash() as $field => $value) {
            $expected[(string) $field] = $this->interpolate((string) $value);
        }

        foreach ($this->members() as $member) {
            foreach ($expected as $field => $value) {
                [$found, $actual] = $this->resolveMemberField($member, $field);

                if (!$found || $this->normalize($actual) !== $value) {
                    continue 2;
                }
            }
            $this->variables[$name] = (string) $member['@id'];
            return;
        }
        $this->fail(sprintf(
            'Aucun élément de la liste ne correspond à %s. Réponse : %s',
            json_encode($expected, \JSON_UNESCAPED_UNICODE),
            $this->body,
        ));
    }

    /** Et je mémorise comme "conversation" le premier élément de la liste */
    #[When('/^je mémorise comme "([^"]+)" le premier élément de la liste$/')]
    public function rememberFirstMember(string $name): void
    {
        $members = $this->members();
        $this->assertNotEmpty($members, 'La liste est vide.');
        $this->variables[$name] = (string) $members[0]['@id'];
    }

    /** Alors le code de réponse est 201 */
    #[Then('/^le code de réponse est (\d{3})$/')]
    public function assertStatusCode(string $expected): void
    {
        $this->assertSame(
            (int) $expected,
            $this->statusCode,
            sprintf("Statut HTTP inattendu. Corps de la réponse :\n%s", $this->body),
        );
    }

    /** Et le champ "status" vaut "confirmed" | Et le champ "seatsAvailable" vaut 0 | Et le champ "x" vaut null */
    #[Then('/^le champ "([^"]+)" vaut (.+)$/')]
    public function assertFieldEquals(string $path, string $expected): void
    {
        [$found, $value] = $this->resolve($path);
        $this->assertTrue($found, sprintf("Le champ « %s » est absent. Réponse :\n%s", $path, $this->body));

        $this->assertSame(
            $this->parseLiteral($expected),
            $this->normalize($value),
            sprintf('Valeur inattendue pour « %s ». Réponse : %s', $path, $this->body),
        );
    }

    /** Et le champ "driver.email" est absent */
    #[Then('/^le champ "([^"]+)" est absent$/')]
    public function assertFieldAbsent(string $path): void
    {
        [$found] = $this->resolve($path);
        $this->assertFalse($found, sprintf('Le champ « %s » ne devrait pas être présent. Réponse : %s', $path, $this->body));
    }

    /** Et la liste contient 3 éléments (compte total, hors pagination) */
    #[Then('/^la liste contient (\d+) éléments?$/')]
    public function assertListSize(string $expected): void
    {
        $this->assertIsArray($this->json, sprintf('La réponse n\'est pas une liste : %s', $this->body));
        $total = $this->json['totalItems'] ?? $this->json['hydra:totalItems'] ?? \count($this->members());

        $this->assertSame((int) $expected, (int) $total, sprintf('Taille de liste inattendue. Réponse : %s', $this->body));
    }

    /** Et le corps de la réponse contient "complet" (texte brut ; évitez les accents, le JSON peut les échapper) */
    #[Then('/^le corps de la réponse contient "([^"]+)"$/')]
    public function assertBodyContains(string $text): void
    {
        $this->assertStringContainsString($text, $this->body);
    }

    /**
     * Et "alice@covoit.test" a 2 notifications de type "booking_confirmed"
     * Interroge l'API en tant que cette personne, SANS modifier la dernière réponse conservée par le scénario.
     */
    #[Then('/^"([^"]+)" a (\d+) notifications? de type "([^"]+)"$/')]
    public function assertNotificationCount(string $email, string $expected, string $type): void
    {
        $response = $this->http->request('GET', '/api/notifications?type='.$type, [
            'headers' => [
                'Accept' => 'application/ld+json',
                'Authorization' => 'Bearer '.$this->tokenFor($email),
            ],
        ]);
        $data = $response->toArray();
        $total = $data['totalItems'] ?? $data['hydra:totalItems'] ?? \count($data['member'] ?? $data['hydra:member'] ?? $data);

        $this->assertSame(
            (int) $expected,
            (int) $total,
            sprintf('Nombre de notifications « %s » inattendu pour %s.', $type, $email),
        );
    }

    private function request(string $actor, string $method, string $url, ?string $body): void
    {
        $headers = ['Accept' => 'application/ld+json'];
        if (self::ANONYMOUS !== $actor) {
            $headers['Authorization'] = 'Bearer '.$this->tokenFor(trim($actor, '"'));
        }

        $options = [];
        if (null !== $body) {
            $headers['Content-Type'] = 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json';
            $options['body'] = $this->interpolate($body);
        }
        $options['headers'] = $headers;

        $this->store($this->http->request($method, $this->interpolate($url), $options));
    }

    /** Jeton JWT de l'utilisateur (mot de passe des fixtures), obtenu au premier usage. */
    private function tokenFor(string $email): string
    {
        if (isset($this->tokens[$email])) {
            return $this->tokens[$email];
        }

        $response = $this->http->request('POST', '/api/auth/login', [
            'headers' => ['Accept' => 'application/json'],
            'json' => ['email' => $email, 'password' => self::PASSWORD],
        ]);
        $this->assertSame(200, $response->getStatusCode(), sprintf('Connexion impossible pour %s.', $email));

        return $this->tokens[$email] = (string) $response->toArray()['token'];
    }

    private function store(ResponseInterface $response): void
    {
        $this->statusCode = $response->getStatusCode();
        $this->body = $response->getContent(false);
        $this->json = '' === $this->body ? null : json_decode($this->body, true);
    }

    /** Remplace chaque {nom} par la valeur mémorisée sous ce nom. */
    private function interpolate(string $text): string
    {
        return (string) preg_replace_callback(
            '/\{([a-z][a-z0-9_]*)\}/',
            fn (array $match): string => $this->variables[$match[1]]
                ?? throw new \RuntimeException(sprintf('La variable « %s » n\'a pas été mémorisée.', $match[1])),
            $text,
        );
    }

    /**
     * Éléments de la dernière réponse si c'est une collection, quel que soit le format Hydra configuré.
     *
     * @return list<array<string, mixed>>
     */
    private function members(): array
    {
        $this->assertIsArray($this->json, sprintf('La réponse n\'est pas du JSON exploitable : %s', $this->body));
        $members = $this->json['member'] ?? $this->json['hydra:member'] ?? $this->json;
        $this->assertIsArray($members);

        return array_values($members);
    }

    /**
     * Suit un chemin « a.b.0.c » dans la dernière réponse. `member` est aussi cherché sous le nom `hydra:member`.
     *
     * @return array{bool, mixed} [trouvé, valeur]
     */
    private function resolve(string $path): array
    {
        $value = $this->json;
        foreach (explode('.', $path) as $segment) {
            if (!\is_array($value)) {
                return [false, null];
            }
            if ('member' === $segment && !\array_key_exists('member', $value)) {
                $segment = 'hydra:member';
            }
            if (!\array_key_exists($segment, $value)) {
                return [false, null];
            }
            $value = $value[$segment];
        }

        return [true, $value];
    }

    /** Représentation texte comparable : true, false, null, nombres et chaînes. */
    private function normalize(mixed $value): string
    {
        return match (true) {
            null === $value => 'null',
            true === $value => 'true',
            false === $value => 'false',
            \is_array($value) => (string) json_encode($value, \JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }

    /** « "texte" » devient texte ; 2, true, false et null restent tels quels. */
    private function parseLiteral(string $raw): string
    {
        $raw = trim($raw);
        if (1 === preg_match('/^"(.*)"$/s', $raw, $match)) {
            return $this->interpolate($match[1]);
        }

        return $raw;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(
                $message ?: sprintf(
                    'Valeurs différentes. Attendu : %s ; obtenu : %s',
                    var_export($expected, true),
                    var_export($actual, true),
                ),
            );
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        if (!$condition) {
            throw new \RuntimeException($message ?: 'La condition devait être vraie.');
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        if ($condition) {
            throw new \RuntimeException($message ?: 'La condition devait être fausse.');
        }
    }

    private function assertIsString(mixed $value, string $message = ''): void
    {
        if (!\is_string($value)) {
            throw new \RuntimeException($message ?: 'La valeur doit être une chaîne de caractères.');
        }
    }

    private function assertIsArray(mixed $value, string $message = ''): void
    {
        if (!\is_array($value)) {
            throw new \RuntimeException($message ?: 'La valeur doit être un tableau.');
        }
    }

    private function assertNotEmpty(mixed $value, string $message = ''): void
    {
        if (empty($value)) {
            throw new \RuntimeException($message ?: 'La valeur ne doit pas être vide.');
        }
    }

    private function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
    {
        if (!str_contains($haystack, $needle)) {
            throw new \RuntimeException(
                $message ?: sprintf('Le texte « %s » est absent.', $needle),
            );
        }
    }

    private function fail(string $message): never
    {
        throw new \RuntimeException($message);
    }

    /**
     * Résout un chemin dans un élément de collection.
     *
     * Exemple : trip.@id
     *
     * @return array{bool, mixed}
     */
    private function resolveMemberField(array $member, string $path): array
    {
        $value = $member;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return [false, null];
            }

            $value = $value[$segment];
        }

        return [true, $value];
    }
}
