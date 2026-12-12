<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\ExactFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Trait\TimeTrait;
use App\Processor\ReviewProcessor;
use App\Repository\ReviewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Avis (note de 1 à 5 et commentaire) laissé par un passager sur le conducteur d'une réservation terminée
 * Le sens est unique : le passager évalue le conducteur. Le conducteur n'évalue pas ses passagers, car l'intérêt d'une
 * note est d'informer les futurs passagers sur la fiabilité d'un conducteur. Seuls les conducteurs ont donc une note
 * moyenne
 * API :
 *
 *  | Opération | Qui |
 *  |-----------------------------------|--------------------------------------------------------------------|
 *  | GET /api/reviews | tout utilisateur connecté (les avis sont publics) |
 *  | GET /api/reviews/{id} | tout utilisateur connecté |
 *  | GET /api/users/{userId}/reviews | tout utilisateur connecté : les avis reçus par ce conducteur |
 *  | POST /api/reviews | le passager d'une réservation `completed` |
 *  | PATCH /api/reviews/{id} | l'auteur de l'avis (ou un admin) : note et commentaire |
 *
 * Il n'y a pas de DELETE (la modération par un admin pourra venir plus tard)
 *
 * Règles (ReviewProcessor) :
 * - seul le passager de la réservation peut déposer un avis (403 pour le conducteur et pour tout autre) ;
 *  - la réservation doit être `completed` ;
 *  - l'auteur est l'utilisateur connecté et le destinataire (`reviewedUser`) est le conducteur du trajet, DÉDUIT. Le
 *    client ne les fournit pas (ils n'appartiennent pas aux groupes d'écriture) ;
 *  - un seul avis par réservation : la contrainte d'unicité `(booking_id, author_id)` et un contrôle dans le
 *    processor (qui renvoie un 422 clair) l'imposent. L'auteur étant toujours le passager, elle suffit telle quelle ;
 *  - la note moyenne du conducteur (`User::$ratingAverage`) est recalculée à chaque création ou modification.
 *
 * Index sur `reviewed_user_id` : accélère le calcul de la moyenne et la liste des avis reçus
 *
 * Sérialisation en lecture : la réservation est renvoyée en IRI (la réservation elle-même reste protégée), l'auteur et
 * le destinataire sont embarqués avec leurs champs publics. Les dates viennent de TimeTrait
 */
#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(columns: ['booking_id', 'author_id'])]
#[ORM\Index(columns: ['reviewed_user_id'])]
#[ApiResource(
    operations: [
        new GetCollection(
            parameters: [
                'author' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'author',
                    description: 'Filtrage les avis selon leur auteur.'
                ),
                'booking' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'booking',
                    description: 'Filtrage les avis selon leur réservation.'
                ),
                'rating' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'rating',
                    description: 'Filtrage les avis selon leur note.'
                ),
            ]
        ),
        new GetCollection(
            uriTemplate: '/users/{userId}/reviews',
            uriVariables: ['userId' => new Link(toProperty: 'reviewedUser', fromClass: User::class)],
            parameters: [
                'rating' => new QueryParameter(
                    filter: new ExactFilter(),
                    property: 'rating',
                    description: 'Filtrage les avis reçus selon leur note.'
                )
            ]
        ),
        new Get(),
        new Post(
            denormalizationContext: ['groups' => ['review:write', 'review:create']],
            security: "is_granted('ROLE_USER')",
            processor: ReviewProcessor::class
        ),
        new Patch(
            denormalizationContext: ['groups' => ['review:write']],
            security: "is_granted('ROLE_ADMIN') or object.getAuthor() == user",
            processor: ReviewProcessor::class
        ),
    ],
    normalizationContext: ['groups' => ['review:read', 'user:public', 'timestamp:read']],
    order: ['createdAt' => 'DESC'],
)]
class Review
{
    use TimeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['review:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['review:read'])]
    private ?User $author = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['review:read'])]
    private ?User $reviewedUser = null;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 5)]
    #[Assert\NotNull]
    #[Groups(['review:read', 'review:write'])]
    private ?int $rating = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 1000)]
    #[Groups(['review:read', 'review:write'])]
    private ?string $comment = null;

    #[ORM\OneToOne(inversedBy: 'review', cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(unique: true, nullable: false)]
    #[Assert\NotNull]
    #[Groups(['review:read', 'review:create'])]
    private ?Booking $booking = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function setAuthor(?User $author): static
    {
        $this->author = $author;

        return $this;
    }

    public function getReviewedUser(): ?User
    {
        return $this->reviewedUser;
    }

    public function setReviewedUser(?User $reviewedUser): static
    {
        $this->reviewedUser = $reviewedUser;

        return $this;
    }

    public function getRating(): ?int
    {
        return $this->rating;
    }

    public function setRating(int $rating): static
    {
        $this->rating = $rating;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getBooking(): ?Booking
    {
        return $this->booking;
    }

    public function setBooking(Booking $booking): static
    {
        $this->booking = $booking;

        return $this;
    }
}
