<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Trait\TimeTrait;
use App\Processor\BookingProcessor;
use App\Repository\BookingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réservation d'un ou plusieurs sièges d'un trajet par un passager.
 *
 * API (`/api/bookings`) :
 *
 *  | Opération | Qui |
 *  |----------------------------|----------------------------------------------------------------------------|
 *  | GET /api/bookings | un passager voit les siennes, un conducteur celles de ses trajets, un admin tout |
 *  | GET /api/bookings/{id} | le passager, le conducteur du trajet ou un admin |
 *  | POST /api/bookings | tout utilisateur connecté (il devient le passager) |
 *  | PATCH /api/bookings/{id} | le passager, le conducteur ou un admin ; seul `status` est modifiable |
 *
 * Il n'y a pas de DELETE : une réservation s'annule (`PATCH {"status":"cancelled"}`)
 *
 * Règles : toutes dans BookingProcessor (places restantes sans surbooking, réservation de son propre trajet refusée,
 * transitions de statut selon le rôle, passage du trajet à `full`, notifications). La restriction de la liste au
 * passager et au conducteur est faite par BookingVisibilityExtension.
 *
 * Prix : le prix par place est copié depuis le trajet au moment de la réservation (`pricePerSeat`), et le total est
 * calculé par l'entité (`totalPrice`). Modifier plus tard le prix du trajet ne change donc pas les réservations
 * existantes : le passager paie ce qu'il a vu en réservant
 *
 * Sérialisation en lecture : le passager est embarqué avec ses champs publics, le trajet est renvoyé sous forme d'IRI
 * (`/api/trips/{id}`), les dates viennent du groupe `timestamp:read`. Le client ne peut envoyer que le trajet et le
 * nombre de places à la création (`booking:create`), puis le statut (`booking:update`)
 *
 * Index `(trip_id, status)` : accélère le comptage des places prises, effectué à chaque réservation
 *
 * Les dates `createdAt` / `updatedAt` sont gérées par TimeTrait
 */
#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['trip_id', 'status'])]
#[ApiResource(
    operations: [
        new GetCollection(
            parameters: [
                'status' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'status'
                ),
                'trip' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'trip'
                )
            ]
        ),
        new Get(security: "is_granted('ROLE_ADMIN')
            or object.getPassenger() == user
            or object.getTrip().getDriver() == user"),
        new Post(
            denormalizationContext: ['groups' => ['booking:create']],
            processor: BookingProcessor::class
        ),
        new Patch(
            denormalizationContext: ['groups' => ['booking:update']],
            security: "is_granted('ROLE_ADMIN')
                or object.getPassenger() == user
                or object.getTrip().getDriver() == user",
            processor: BookingProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['booking:read', 'user:public', 'timestamp:read']],
    order: ['createdAt' => 'DESC'],
)]
class Booking
{
    use TimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['booking:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['booking:read'])]
    private ?User $passenger = null;

    #[ORM\Column]
    #[Assert\Positive]
    #[Assert\NotNull]
    #[Groups(['booking:read', 'booking:create'])]
    private ?int $seatsBooked = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Groups(['booking:read'])]
    private ?string $pricePerSeat = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Groups(['booking:read'])]
    private ?string $totalPrice = null;

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['booking:read', 'booking:create'])]
    private ?Trip $trip = null;

    #[ORM\Column(enumType: BookingStatus::class)]
    #[Groups(['booking:read', 'booking:update'])]
    private ?BookingStatus $status = null;

    /**
     * @var Collection<int, Payment>
     */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'booking')]
    private Collection $payments;

    #[ORM\OneToOne(mappedBy: 'booking', cascade: ['persist', 'remove'])]
    private ?Review $review = null;

    public function __construct()
    {
        $this->payments = new ArrayCollection();
        $this->status = BookingStatus::CONFIRMED;
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getSeatsBooked(): ?int
    {
        return $this->seatsBooked;
    }

    /** Définit le nombre de places et recalcule le total */
    public function setSeatsBooked(int $seatsBooked): static
    {
        $this->seatsBooked = $seatsBooked;
        $this->computeTotalPrice();

        return $this;
    }

    public function getPricePerSeat(): ?string
    {
        return $this->pricePerSeat;
    }

    /**
     * Définit le prix par place et recalcule le total.
     * L'ordre des deux setters (places, prix) n'a pas d'importance : le total est calculé dès que les deux valeurs sont
     * connues
     */
    public function setPricePerSeat(string $pricePerSeat): static
    {
        $this->pricePerSeat = $pricePerSeat;
        $this->computeTotalPrice();

        return $this;
    }

    public function getTotalPrice(): ?string
    {
        return $this->totalPrice;
    }

    public function setTotalPrice(string $totalPrice): static
    {
        $this->totalPrice = $totalPrice;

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

    public function getStatus(): ?BookingStatus
    {
        return $this->status;
    }

    public function setStatus(BookingStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return Collection<int, Payment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function addPayment(Payment $payment): static
    {
        if (!$this->payments->contains($payment)) {
            $this->payments->add($payment);
            $payment->setBooking($this);
        }

        return $this;
    }

    public function removePayment(Payment $payment): static
    {
        if ($this->payments->removeElement($payment)) {
            // set the owning side to null (unless already changed)
            if ($payment->getBooking() === $this) {
                $payment->setBooking(null);
            }
        }

        return $this;
    }

    public function getReview(): ?Review
    {
        return $this->review;
    }

    public function setReview(Review $review): static
    {
        // set the owning side of the relation if necessary
        if ($review->getBooking() !== $this) {
            $review->setBooking($this);
        }

        $this->review = $review;

        return $this;
    }

    /**
     * Calcule `totalPrice = pricePerSeat × seatsBooked`, arrondi à 2 décimales.
     *
     * Utilise `bcmul()` (arithmétique à précision arbitraire, extension PHP `bcmath` requise) plutôt qu'un produit
     * de flottant
     * @return void
     */
    private function computeTotalPrice(): void
    {
        if (null === $this->pricePerSeat || null === $this->seatsBooked) {
            return;
        }
        /** @var numeric-string $pricePerSeat */
        $pricePerSeat = $this->pricePerSeat;

        $this->totalPrice = bcmul($pricePerSeat, (string) $this->seatsBooked, 2);
    }
}
