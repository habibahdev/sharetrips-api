<?php

namespace App\Entity;

use App\Repository\TripStopRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Processor\TripStopProcessor;

/**
 * Arrêt intermédiaire d'un trajet, ordonné par sa position.
 * C'est une sous-ressource de `Trip` : elle n'a pas d'URL propre mais vit sous `/api/trips/{tripId}/stops`
 *
 * API :
 *
 * | Opération | Qui |
 *  |------------------------------------------|-------------------------------------------------------|
 *  | GET /api/trips/{tripId}/stops | tout utilisateur connecté |
 *  | GET /api/trips/{tripId}/stops/{id} | tout utilisateur connecté |
 *  | POST /api/trips/{tripId}/stops | le conducteur du trajet ou un admin |
 *  | PATCH /api/trips/{tripId}/stops/{id} | le conducteur du trajet ou un admin |
 *  | DELETE /api/trips/{tripId}/stops/{id} | le conducteur du trajet ou un admin |
 *
 * Les règles (trajet encore modifiable, 10 arrêts maximum, heure d'arrivée dans le créneau du trajet, notification
 * des passagers) sont dans TripStopProcessor. Pour PATCH et DELETE, l'expression `security` utilise `object.getTrip()`;
 * pour POST, le contrôle du conducteur est fait par le processor, car l'arrêt n'est pas encore rattaché à son trajet au
 * moment où la sécurité est évaluée
 *
 * Positions : elles ne sont pas uniques (aucune contrainte en base). Cela permet d'échanger deux arrêts en deux
 * requêtes successives ; à égalité, `Trip::$stops` départage par identifiant.
 *
 * Groupes de sérialisation :
 * - `trip:read` / `trip:create` : quand l'arrêt est embarqué dans un trajet (lecture du trajet, création du trajet avec
 * des arrêts)
 * - `stop:read` / `stop:write` : quand on s'adresse directement à l'arrêt via `/api/trips/{id}/stops`
 */
#[ORM\Entity(repositoryClass: TripStopRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/trips/{tripId}/stops',
            uriVariables: [
                'tripId' => new Link(
                    toProperty: 'trip',
                    fromClass: Trip::class
                ),
            ],
            order: ['position' => 'ASC', 'id' => 'ASC'],
            normalizationContext: ['groups' => ['stop:read']],
        ),
        new Get(
            uriTemplate: '/trips/{tripId}/stops/{id}',
            uriVariables: [
                'tripId' => new Link(
                    toProperty: 'trip',
                    fromClass: Trip::class
                ),
                'id' => new Link(fromClass: TripStop::class),
            ],
            normalizationContext: ['groups' => ['stop:read']],
        ),
        new Post(
            uriTemplate: '/trips/{tripId}/stops',
            uriVariables: [
                'tripId' => new Link(fromClass: Trip::class),
            ],
            normalizationContext: ['groups' => ['stop:read']],
            denormalizationContext: ['groups' => ['stop:write']],
            read: false,
            processor: TripStopProcessor::class,
        ),
        new Patch(
            uriTemplate: '/trips/{tripId}/stops/{id}',
            uriVariables: [
                'tripId' => new Link(
                    toProperty: 'trip',
                    fromClass: Trip::class
                ),
                'id' => new Link(fromClass: TripStop::class),
            ],
            normalizationContext: ['groups' => ['stop:read']],
            denormalizationContext: ['groups' => ['stop:write']],
            security: "is_granted('ROLE_ADMIN') or object.getTrip().getDriver() == user",
            processor: TripStopProcessor::class,
        ),
        new Delete(
            uriTemplate: '/trips/{tripId}/stops/{id}',
            uriVariables: [
                'tripId' => new Link(
                    toProperty: 'trip',
                    fromClass: Trip::class
                ),
                'id' => new Link(fromClass: TripStop::class),
            ],
            security: "is_granted('ROLE_ADMIN') or object.getTrip().getDriver() == user",
            processor: TripStopProcessor::class,
        ),
    ],
)]
class TripStop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['stop:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Groups(['trip:read', 'trip:create', 'stop:read', 'stop:write'])]
    private ?string $address = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Groups(['trip:read', 'trip:create', 'stop:read', 'stop:write'])]
    private ?int $position = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['trip:read', 'trip:create', 'stop:read', 'stop:write'])]
    private ?\DateTimeImmutable $estimatedArrivalAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne(inversedBy: 'tripStops')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Trip $trip = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getEstimatedArrivalAt(): ?\DateTimeImmutable
    {
        return $this->estimatedArrivalAt;
    }

    public function setEstimatedArrivalAt(?\DateTimeImmutable $estimatedArrivalAt): static
    {
        $this->estimatedArrivalAt = $estimatedArrivalAt;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getTrip(): ?Trip
    {
        return $this->trip;
    }

    public function setTrip(?Trip $trip): static
    {
        $this->trip = $trip;

        return $this;
    }
}
