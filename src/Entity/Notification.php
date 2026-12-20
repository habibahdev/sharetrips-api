<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Enum\Type\NotificationType;
use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Notification destinée à un utilisateur, générée par le système à la suite d'un événement métier
 *
 * Les notifications ne sont jamais créées par l'API : il n'y a pas de POST (une tentative renvoie 405). Elles sont
 * produites par NotificationService, appelée par les processors (réservation, annulation, modification de trajet,
 * paiement, message, avis). L'utilisateur ne fait que les consulter, les marquer comme lues et les supprimer
 *
 * API (`/api/notifications`) :
 *
 *  | Opération | Qui |
 *  |---------------------------------|------------------------------------------------------------------|
 *  | GET /api/notifications | chacun ne voit QUE les siennes, y compris un admin |
 *  | GET /api/notifications/{id} | le destinataire |
 *  | PATCH /api/notifications/{id} | le destinataire : `{"isRead": true}` |
 *  | DELETE /api/notifications/{id} | le destinataire |
 *
 * Filtres : `isRead` (`?isRead=false` pour les non lues ; `totalItems` sert de compteur) et `type`
 *
 * Tri : de la plus récente à la plus ancienne
 *
 * Index (recipient_id, is_read)` : accélère "mes notifications non lues"
 *
 * Lien avec l'objet concerné : `relatedEntityType` et `relatedEntityId` désignent l'objet à ouvrir (une réservation,
 * un trajet...) sans clé étrangère : c'est un lien "polymorphe" volontairement souple
 *
 * Le destinataire n'est pas exposé : il est implicite (c'est l'utilisateur connecté). La relation est unidirectionnelle
 * `User` n'a pas de collection de notifications, car elle pourrait devenir très grande ; on les lit par requête paginée
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(columns: ['recipient_id', 'is_read'])]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('ROLE_USER')",
            parameters: [
                'isRead' => new QueryParameter(
                    filter: new BooleanFilter(),
                    property: 'isRead',
                    description: 'Filtrer les notifications selon leur état de lecture.'
                ),
                'type' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'type',
                    description: 'Filtrer les notifications selon leur type.'
                ),
            ]
        ),
        new Get(security: 'object.getRecipient() == user'),
        new Patch(
            denormalizationContext: ['groups' => ['notification:update']],
            security: 'object.getRecipient() == user'
        ),
        new Delete(security: 'object.getRecipient() == user'),
    ],
    normalizationContext: ['groups' => ['notification:read']],
    order: ['createdAt' => 'DESC'],
)]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['notification:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'notifications')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $recipient = null;

    #[ORM\Column(length: 255)]
    #[Groups(['notification:read'])]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['notification:read'])]
    private ?string $message = null;

    #[ORM\Column]
    #[Groups(['notification:read', 'notification:update'])]
    private ?bool $isRead = false;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['notification:read'])]
    private ?string $relatedEntityType = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['notification:read'])]
    private ?int $relatedEntityId = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['notification:read'])]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column]
    #[Groups(['notification:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(enumType: NotificationType::class)]
    #[Groups(['notification:read'])]
    private ?NotificationType $type = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecipient(): ?User
    {
        return $this->recipient;
    }

    public function setRecipient(?User $recipient): static
    {
        $this->recipient = $recipient;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function isRead(): ?bool
    {
        return $this->isRead;
    }

    public function getIsRead(): ?bool
    {
        return $this->isRead;
    }

    /**
     * Setter utilisé par la désérialisation d'un `PATCH {"isRead":true}`
     * - true sur une notification non lue : le marque comme lue (`readAt` est alors renseigné)
     * - true sur une notification déjà lue : sans effet, la date de première lecture est conservée
     * - false : ignoré, une notification lue ne redevient pas non lue
     */
    public function setIsRead(bool $isRead): static
    {
        if ($isRead && !$this->isRead) {
            $this->markAsRead();
        }

        return $this;
    }

    public function getRelatedEntityType(): ?string
    {
        return $this->relatedEntityType;
    }

    public function setRelatedEntityType(?string $relatedEntityType): static
    {
        $this->relatedEntityType = $relatedEntityType;

        return $this;
    }

    public function getRelatedEntityId(): ?int
    {
        return $this->relatedEntityId;
    }

    public function setRelatedEntityId(?int $relatedEntityId): static
    {
        $this->relatedEntityId = $relatedEntityId;

        return $this;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function setReadAt(?\DateTimeImmutable $readAt): static
    {
        $this->readAt = $readAt;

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

    public function getType(): ?NotificationType
    {
        return $this->type;
    }

    public function setType(NotificationType $type): static
    {
        $this->type = $type;

        return $this;
    }

    /**
     * Marque la notification comme lues et enregistre l'instant de lecture
     * Garde `isRead` et `readAt` cohérents : on ne modifie jamais l'un sans l'autre
     */
    public function markAsRead(): static
    {
        $this->isRead = true;
        $this->readAt = new \DateTimeImmutable();
        return $this;
    }
}
