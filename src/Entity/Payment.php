<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Enum\Method\PaymentMethod;
use App\Entity\Enum\Status\PaymentStatus;
use App\Entity\Trait\TimeTrait;
use App\Processor\PaymentProcessor;
use App\Repository\PaymentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paiement d'une réservation, en espèce ou en carte.
 *
 * API (`/api/payments`) :
 *
 *  | Opération | Qui |
 *  |----------------------------|---------------------------------------------------------------------------|
 *  | GET /api/payments | un passager voit les siens, un conducteur ceux de ses trajets, un admin tout |
 *  | GET /api/payments/{id} | le passager, le conducteur du trajet ou un admin |
 *  | POST /api/payments | le passager de la réservation |
 *  | PATCH /api/payments/{id} | selon la transition (voir ci-dessous) ; seul `status` est modifiable |
 *
 * Il n'y a pas de DELETE
 *
 * Règles @see PaymentProcessor : à la création, le client ne fournit que la réservation et le mode
 * de paiement ; le montant est celui de la réservation, la devise `EUR` et le statut `pending`. Un seul paiement actif
 * (`pending` ou `succeeded`) par réservation
 *
 * Traitement de statut :
 *  - `pending` → `cancelled` : le passager (ou un admin)
 *  - `pending` → `succeeded` / `failed` : le conducteur pour un paiement `cash`, un admin pour tout
 *  - `succeeded` → `refunded` : un admin
 *
 * Paiement par carte : aucun prestataire n'est branché ; un admin joue provisoirement le rôle du futur webhook
 * `providerTransactionId` est prévu pour stocker la référence de l'opération chez ce prestataire
 *
 * Visibilité de la liste : PaymentVisibilityExtension (passager ou conducteur de la réservation concernée)
 *
 * Les dates `createdAt` / `updatedAt` sont gérées par TimeTrait
 */
#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('ROLE_USER')",
            parameters: [
                'booking' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'booking',
                    description: 'Filtrer les paiements selon leur réservation.'
                ),
                'status' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'status',
                    description: 'Filtrer les paiements selon le statut.'
                ),
                'method' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'method',
                    description: 'Filtrer les paiements selon le mode de paiement.'
                ),
            ]
        ),
        new Get(
            security: "is_granted('ROLE_ADMIN') or object.getBooking().getPassenger() == user
            or object.getBooking().getTrip().getDriver() == user",
        ),
        new  Post(
            denormalizationContext: ['groups' => ['payment:create']],
            security: "is_granted('ROLE_USER')",
            processor: PaymentProcessor::class
        ),
        new Patch(
            denormalizationContext: ['groups' => ['payment:update']],
            security: "is_granted('ROLE_ADMIN')
        or object.getBooking().getPassenger() == user
        or object.getBooking().getTrip().getDriver() == user",
            processor: PaymentProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['payment:read', 'user:public', 'timestamp:read']],
    order: ['createdAt' => 'DESC'],
)]
class Payment
{
    use TimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['payment:read'])]
    private ?int $id = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\Positive]
    #[Groups(['payment:read'])]
    private ?string $amount = null;

    #[ORM\Column(length: 3)]
    #[Assert\Currency]
    #[Groups(['payment:read'])]
    private ?string $currency = null;

    #[ORM\Column(length: 255, unique:true, nullable: true)]
    private ?string $providerTransactionId = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['payment:read'])]
    private ?User $confirmedBy = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['payment:read'])]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['payment:read', 'payment:create'])]
    private ?Booking $booking = null;

    #[ORM\Column(enumType: PaymentMethod::class)]
    #[Assert\NotNull]
    #[Groups(['payment:read', 'payment:create'])]
    private ?PaymentMethod $method = null;

    #[ORM\Column(enumType: PaymentStatus::class)]
    #[Groups(['payment:read', 'payment:update'])]
    private ?PaymentStatus $status = null;

    public function __construct()
    {
        $this->status = PaymentStatus::PENDING;
        $this->currency = 'EUR';
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAmount(): ?string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function getProviderTransactionId(): ?string
    {
        return $this->providerTransactionId;
    }

    public function setProviderTransactionId(?string $providerTransactionId): static
    {
        $this->providerTransactionId = $providerTransactionId;

        return $this;
    }

    public function getConfirmedBy(): ?User
    {
        return $this->confirmedBy;
    }

    public function setConfirmedBy(?User $confirmedBy): static
    {
        $this->confirmedBy = $confirmedBy;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeImmutable $paidAt): static
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function getBooking(): ?Booking
    {
        return $this->booking;
    }

    public function setBooking(?Booking $booking): static
    {
        $this->booking = $booking;

        return $this;
    }

    public function getMethod(): ?PaymentMethod
    {
        return $this->method;
    }

    public function setMethod(PaymentMethod $method): static
    {
        $this->method = $method;

        return $this;
    }

    public function getStatus(): ?PaymentStatus
    {
        return $this->status;
    }

    public function setStatus(PaymentStatus $status): static
    {
        $this->status = $status;

        return $this;
    }
}
