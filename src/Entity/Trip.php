<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\PartialSearchFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Trait\TimeTrait;
use App\Processor\TripProcessor;
use App\Repository\TripRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Attribute\SerializedName;
use ApiPlatform\Doctrine\Orm\Filter\RangeFilter;

/**
 * Trajet de covoiturage publié par un conducteur : un départ, une destination, des arrêts éventuels, un prix par place,
 * un nombre de places, et un statut qui suit son cycle de vie @see TripStatus
 *
 * API (`/api/trips`) :
 *
 *  | Opération                | Qui                                                              |
 *  |--------------------------|------------------------------------------------------------------|
 *  | GET /api/trips           | tout utilisateur connecté, avec les restrictions de visibilité ci-dessous |
 *  | GET /api/trips/{id}      | tout utilisateur connecté                                        |
 *  | POST /api/trips          | tout utilisateur connecté (il devient le conducteur)             |
 *  | PATCH /api/trips/{id}    | le conducteur ou un admin                                        |
 *
 * Il n'y a pas de DELETE : un trajet s'annule (`PATCH {"status":"cancelled"}`), ce qui annule aussi les réservations et
 * prévient les passagers.
 *
 * Visibilité : un utilisater non admin ne voit dans la liste que les trajets `published` ou `full`, plus les siens quel
 * que soit leur statut
 *
 * Recherche : `departure` et `destination`, `status`, `departureAt[after|before]`, `pricePerSeat` et `seatsOffered`
 * (`[gte]`, `[lte]`...), tri par `departureAt` ou `pricePerSeat`
 * Le tri par défaut est la date de départ croissante
 *
 * Éecritures : toutes les règles dépendant de l'utilisateur ou de l'état (conducteur, véhicule, transistions de statut,
 * places) sont dans TripProcessor. Les groupes `trip:create` (création seule) et `trip:write` (création et
 * modification)
 * distinguent ce qui n'est pas modifiable qu'à la création : le véhicule et les arrêts
 *
 * Sérialisation en lecture : le conducteur et le véhicule sont embarqués avec leurs seuls champs publics
 * (`user:public`, `vehicle:public`). Les dates `createdAt` / `updatedAt` sont gérées par TimeTrait
 */
#[ORM\Entity(repositoryClass: TripRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['departure', 'destination', 'departure_at'])]
#[ApiResource(
    operations: [
        new GetCollection(
            parameters: [
                'departure' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    property: 'departure',
                    description: 'Recherche partielle par adresse de départ'
                ),
                'destination' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    property: 'destination',
                    description: 'Recherche partielle par destination'
                ),
                'status' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    property: 'status',
                    description: 'Filtrage par statut du trajet'
                ),
                'departureAt' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    property: 'departureAt',
                    description: 'Filtrage par date de départ'
                ),
                'pricePerSeat' => new QueryParameter(
                    filter: new RangeFilter(),
                    property: 'pricePerSeat',
                    description: 'Filtrage par prix par place'
                ),
                'orderPricePerSeat' => new QueryParameter(
                    filter: new PartialSearchFilter(),
                    property: 'pricePerSeat',
                    description: 'Filtrage par prix par place'
                ),
            ]
        ),
        new Get(),
        new Post(
            denormalizationContext: ['groups' => ['trip:write', 'trip:create']],
            validationContext: ['groups' => ['Default', 'trip:create']],
            processor: TripProcessor::class
        ),
        new Patch(
            denormalizationContext: ['groups' => ['trip:write']],
            security: "is_granted('ROLE_ADMIN') or object.getDriver() == user",
            processor: TripProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['trip:read', 'user:public', 'vehicle:public']],
    order: ['departureAt' => 'ASC'],
)]
class Trip
{
    use TimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['trip:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Groups(['trip:read', 'trip:write'])]
    private ?string $departure = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Groups(['trip:read', 'trip:write'])]
    private ?string $destination = null;

    #[ORM\Column]
    #[Assert\NotNull]
    #[Assert\GreaterThan('now', groups: ['trip:create'])]
    #[Groups(['trip:read', 'trip:write'])]
    private ?\DateTimeImmutable $departureAt = null;

    #[ORM\Column(nullable: true)]
    #[Assert\GreaterThan(propertyPath: 'departureAt', message: "L'arrivée doit être postérieure au départ.")]
    #[Groups(['trip:read', 'trip:write'])]
    private ?\DateTimeImmutable $estimatedArrivalAt = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    #[Assert\PositiveOrZero]
    #[Assert\NotNull]
    #[Groups(['trip:read', 'trip:write'])]
    private ?string $pricePerSeat = null;

    #[ORM\Column]
    #[Assert\Positive]
    #[Assert\NotNull]
    #[Groups(['trip:read', 'trip:write'])]
    private ?int $seatsOffered = null;

    /**
     * @var Collection<int, Booking>
     */
    #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: 'trip')]
    private Collection $bookings;

    #[ORM\ManyToOne(inversedBy: 'trips')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['trip:read'])]
    private ?User $driver = null;

    #[ORM\ManyToOne(inversedBy: 'trips')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(groups: ['trip:create'])]
    #[Groups(['trip:read', 'trip:create'])]
    private ?Vehicle $vehicle = null;

    #[ORM\Column(enumType: TripStatus::class)]
    #[Groups(['trip:read', 'trip:write'])]
    private ?TripStatus $status = null;

    /**
     * @var Collection<int, TripStop>
     */
    #[ORM\OneToMany(
        targetEntity: TripStop::class,
        mappedBy: 'trip',
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    #[Assert\Valid]
    #[Groups(['trip:read', 'trip:write'])]
    #[SerializedName('stops')]
    private Collection $tripStops;

    public function __construct()
    {
        $this->bookings = new ArrayCollection();
        $this->tripStops = new ArrayCollection();
        $this->status = TripStatus::PUBLISHED;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDeparture(): ?string
    {
        return $this->departure;
    }

    public function setDeparture(string $departure): static
    {
        $this->departure = $departure;

        return $this;
    }

    public function getDestination(): ?string
    {
        return $this->destination;
    }

    public function setDestination(string $destination): static
    {
        $this->destination = $destination;

        return $this;
    }

    public function getDepartureAt(): ?\DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function setDepartureAt(\DateTimeImmutable $departureAt): static
    {
        $this->departureAt = $departureAt;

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

    public function getPricePerSeat(): ?string
    {
        return $this->pricePerSeat;
    }

    public function setPricePerSeat(string $pricePerSeat): static
    {
        $this->pricePerSeat = $pricePerSeat;

        return $this;
    }

    public function getSeatsOffered(): ?int
    {
        return $this->seatsOffered;
    }

    public function setSeatsOffered(int $seatsOffered): static
    {
        $this->seatsOffered = $seatsOffered;

        return $this;
    }

    /**
     * @return Collection<int, Booking>
     */
    public function getBookings(): Collection
    {
        return $this->bookings;
    }

    public function addBooking(Booking $booking): static
    {
        if (!$this->bookings->contains($booking)) {
            $this->bookings->add($booking);
            $booking->setTrip($this);
        }

        return $this;
    }

    public function removeBooking(Booking $booking): static
    {
        if ($this->bookings->removeElement($booking)) {
            // set the owning side to null (unless already changed)
            if ($booking->getTrip() === $this) {
                $booking->setTrip(null);
            }
        }

        return $this;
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

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getStatus(): ?TripStatus
    {
        return $this->status;
    }

    public function setStatus(TripStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return Collection<int, TripStop>
     */
    public function getTripStops(): Collection
    {
        return $this->tripStops;
    }

    public function addTripStop(TripStop $tripStop): static
    {
        if (!$this->tripStops->contains($tripStop)) {
            $this->tripStops->add($tripStop);
            $tripStop->setTrip($this);
        }

        return $this;
    }

    public function removeTripStop(TripStop $tripStop): static
    {
        if ($this->tripStops->removeElement($tripStop)) {
            // set the owning side to null (unless already changed)
            if ($tripStop->getTrip() === $this) {
                $tripStop->setTrip(null);
            }
        }

        return $this;
    }

    /**
     * Nombre de places déjà prises : sommes des places de réservations `confirmed` et `completed`
     * (les annulées et les absences libèrent leurs places).
     *
     * Calculé à partir de la collection `$bookings` : elle est chargée à la demande, à raison d'une requête par trajet.
     * Pour un contr$ole de concurrence (réservation), BookingProcessor n'utilise pas cette méthode mais une requête
     * d'agrégat, qui lit l'état à jour de la base une fois le trajet verrouillé
     * @return int|null
     */
    public function getSeatsBooked(): ?int
    {
        $taken = 0;
        foreach ($this->bookings as $booking) {
            if (\in_array($booking->getStatus(), [BookingStatus::CONFIRMED, BookingStatus::COMPLETED], true)) {
                $taken += (int) $booking->getSeatsBooked();
            }
        }
        return $taken;
    }

    /**
     * Places encore disponibles : places proposées moins places prises, sans jamais descendre sous zéro.
     * Champs calculé, exposé en lecture (`trip:read`) mais sans colonne en base ni écriture possible.
     *
     * Attention au coût : sur une liste de trajet, cette méthode déclenche le chargement des réservations de chaque
     * trajet. Si les listes grossissent, on la remplacera pas une sous-requête de comptage
     * @return int|null
     */
    #[Groups(['trip:read'])]
    public function getSeatsAvailable(): ?int
    {
        return max(0, (int) $this->seatsOffered - $this->getSeatsBooked());
    }
}
