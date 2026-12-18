<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Processor\ConversationProcessor;
use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fil de discussion entre le conducteur d'un trajet et un passager, à propos de ce trajet.
 *
 * Une conversation relie exactement deux personnes : le conducteur (`driver`) et un passager (`passenger`). Le passager
 * n'a pas besoin d'avoir réservé : il peut poser ses questions avant. Il y en a au plus une par couple (trajet,
 * passager)
 *
 * API (`/api/conversations`) :
 *
 *  | Opération | Qui |
 *  |--------------------------------|------------------------------------------------------------------------|
 *  | GET /api/conversations | chacun ne voit que celles où il participe (même un admin) |
 *  | GET /api/conversations/{id} | les deux participants |
 *  | POST /api/conversations | un passager, sur un trajet qu'il ne conduit pas et non annulé |
 *
 * Les messages se lisent et s'écrivent via `/api/messages` ou `/api/conversations/{id}/messages` @see Message
 * Il n'y a ni modification ni supression de conversation
 *
 * Règles : ConversationProcessor (le client n'envoie que le trajet ; passager et conducteur sont déduits) et
 * ConversationVisibilityExtension (restriction de la liste aux participants)
 *
 * Unicité : contrainte `(trip_id, passenger_id)` en base, doublée d'un contrôle dans le processor. Le conducteur
 * (`driver`) est un doublon volontaire de `trip.driver`, conservé pour simplifier les requêtes de visibilité ; il doit
 * toujours lui être égal (garanti par le processor)
 *
 * Tri : la liste est triée par `lastMessageAt` décroissant, c'est-à-dire de la conservation la plus récemment active à
 * la moins récente
 */
#[ORM\Entity(repositoryClass: ConversationRepository::class)]
#[ORM\UniqueConstraint(columns: ['trip_id', 'passenger_id'])]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('ROLE_USER')",
            parameters: [
                'trip' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'trip',
                    description: 'Filtrer les conversations selon le trajet associé.'
                ),
            ]
        ),
        new Get(security: 'object.hasParticipant(user)'),
        new Post(
            security: "is_granted('ROLE_USER')",
            processor: ConversationProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['conversation:read', 'user:public']],
    denormalizationContext: ['groups' => ['conversation:create']],
    order: ['lastMessageAt' => 'DESC']
)]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['conversation:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['conversation:read'])]
    private ?User $driver = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['conversation:read'])]
    private ?User $passenger = null;

    #[ORM\Column]
    #[Groups(['conversation:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['conversation:read'])]
    private ?\DateTimeImmutable $lastMessageAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['conversation:read', 'conversation:create'])]
    private ?Trip $trip = null;

    /**
     * @var Collection<int, Message>
     */
    #[ORM\OneToMany(targetEntity: Message::class, mappedBy: 'conversation')]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $messages;

    public function __construct()
    {
        $this->messages = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->lastMessageAt = $this->createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): ?User
    {
        return $this->driver;
    }

    public function setDriver(?User $driver): static
    {
        $this->driver = $driver;

        return $this;
    }

    public function getPassenger(): ?User
    {
        return $this->passenger;
    }

    public function setPassenger(?User $passenger): static
    {
        $this->passenger = $passenger;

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

    public function getLastMessageAt(): ?\DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    public function setLastMessageAt(?\DateTimeImmutable $lastMessageAt): static
    {
        $this->lastMessageAt = $lastMessageAt;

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

    /**
     * Indique si l'utilisateur est l'un des deux participants (conducteur ou passager)
     *
     * Utilisée par l'expression de sécurité `object.hasParticipant(user)` et par MessageProcessor
     * Un utilisateur sans identifiant (pas encore enregistré) n'est jamais considéré comme participant : sans cette
     * garde, deux comptes non enregistrés (identifiants `null`) seraient jugés égaux
     */
    public function hasParticipant(User $user): bool
    {
        $id = $user->getId();
        return null !== $id && \in_array($id, [$this->driver?->getId(), $this->passenger?->getId()], true);
    }

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function addMessage(Message $message): static
    {
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
            $message->setConversation($this);
        }

        return $this;
    }

    public function removeMessage(Message $message): static
    {
        if ($this->messages->removeElement($message)) {
            // set the owning side to null (unless already changed)
            if ($message->getConversation() === $this) {
                $message->setConversation(null);
            }
        }

        return $this;
    }
}
