<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Processor\MessageProcessor;
use App\Processor\MessageSoftDeleteProcessor;
use App\Repository\MessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Message échangé dans une conversation entre le conducteur et un passager
 *
 * API :
 *
 *  | Opération | Qui |
 *  |-----------------------------------------|---------------------------------------------------------------|
 *  | GET /api/messages | les messages des conversations où l'on participe (même admin) |
 *  | GET /api/conversations/{id}/messages | idem, pour une conversation |
 *  | GET /api/messages/{id} | un participant ; 404 si le message est supprimé |
 *  | POST /api/messages | un participant de la conversation |
 *  | PATCH /api/messages/{id} | le DESTINATAIRE, pour passer `isRead` à `true` |
 *  | DELETE /api/messages/{id} | l'EXPÉDITEUR (suppression logique) |
 *
 * Règles : MessageProcessor (expéditeur déduit, droits d'écriture, date de dernier message, notification),
 * MessageSoftDeleteProcessor (suppression logique) et MessageVisibilityExtension (participants seulement, messages
 * supprimès masqués). Le contenu n'est pas modifiable après l'envoi
 *
 * Suppression logique : `DELETE` ne supprime pas la ligne, il renseigne `deletedAt`. Le message disparaît alors des
 * listes et renvoie 404, mais reste en base (modération, litiges)
 *
 * Tri : du plus récent au plus ancien ; le client peut inverser l'ordre pour l'affichage.
 *
 * Index `(conversation_id, created_at)` ; charge efficacement les messages d'une conversation
 */
#[ORM\Entity(repositoryClass: MessageRepository::class)]
#[ORM\Index(columns: ['conversation_id', 'created_at'])]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('ROLE_USER')",
            parameters: [
                'conversation' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'conversation',
                    description: 'Filter les messages selon leur conversation.'
                ),
                'isRead' => new QueryParameter(
                    filter: new BooleanFilter(),
                    property: 'isRead',
                    description: 'Filtrer les messages selon leur état de lecture'
                ),
            ]
        ),
        new GetCollection(
            uriTemplate: '/conversations/{conversationId}/messages',
            uriVariables: [
                'conversationId' => new Link(
                    toProperty: 'conversation',
                    fromClass: Conversation::class,
                ),
            ],
            security: "is_granted('ROLE_USER')",
        ),
        new Get(security: 'object.getConversation().hasParticipant(user)'),
        new Post(
            denormalizationContext: ['groups' => ['message:create']],
            security: "is_granted('ROLE_USER')",
            processor: MessageProcessor::class
        ),
        new Patch(
            denormalizationContext: ['groups' => ['message:update']],
            security: 'object.isRecipient(user)',
        ),
        new Delete(
            security: 'object.getSender() == user',
            processor: MessageSoftDeleteProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['message:read', 'user:public']],
    order: ['createdAt' => 'DESC']
)]
class Message
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['message:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['message:read'])]
    private ?User $sender = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 2000)]
    #[Groups(['message:read', 'message:create'])]
    private ?string $content = null;

    #[ORM\Column]
    #[Groups(['message:read', 'message:update'])]
    private ?bool $isRead = false;

    #[ORM\Column(nullable: true)]
    #[Groups(['message:read'])]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column]
    #[Groups(['message:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne(inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['message:read', 'message:create'])]
    private ?Conversation $conversation = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSender(): ?User
    {
        return $this->sender;
    }

    public function setSender(?User $sender): static
    {
        $this->sender = $sender;

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;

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
     * - true sur un message non lu : le marque comme lu (`readAt` est alors renseigné)
     * - true sur un message déjà lu : sans effet, la date de première lecture est conservée
     * - false : ignoré, un message lu ne redevient pas non lu
     */
    public function setIsRead(bool $isRead): static
    {
        if ($isRead && !$this->getIsRead()) {
            $this->markAsRead();
        }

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

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static
    {
        $this->deletedAt = $deletedAt;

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

    public function getConversation(): ?Conversation
    {
        return $this->conversation;
    }

    public function setConversation(?Conversation $conversation): static
    {
        $this->conversation = $conversation;

        return $this;
    }

    /**
     * Indique si l'utilisateur est le destinataire du message : l'autre participant de la conversation, pas
     * l'expéditeur.
     *
     * Utilisée par l'expression de sécurité `object.isRecipient(user)` de l'opération PATCH : seul le destinataire
     * peut marquer un message comme lu
     */
    public function isRecipient(User $user): bool
    {
        if (null === $this->conversation || null === $this->sender) {
            return false;
        }
        return $this->conversation->hasParticipant($user) && $this->sender->getId() !== $user->getId();
    }

    /**
     * Marque le message comme lu et enregistre l'instant de lecture.
     * Garde `isRead` et `readAt` cohérents : on ne modifie jamais l'un sans l'autre
     */
    public function markAsRead(): static
    {
        $this->isRead = true;
        $this->readAt = new \DateTimeImmutable();

        return $this;
    }
}
