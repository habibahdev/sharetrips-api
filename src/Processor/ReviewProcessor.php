<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Review;
use App\Entity\User;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Règles métier des écritures sur un avis (`Review`) et mise à jour de la note moyenne des conducteurs.
 *
 * Le sens des avis est UNIQUE : le passager évalue le conducteur. Le conducteur n'évalue pas ses passagers.
 *
 * Opérations concernées (déclarées dans `Review` via `processor: ReviewProcessor::class`) :
 * - `POST /api/reviews` : déposer un avis ;
 * - `PATCH /api/reviews/{id}` : modifier sa note ou son commentaire (réservé à l'auteur, par l'expression
 *   `security` de l'opération).
 *
 * Il n'y a pas de `DELETE` (la modération par un admin pourra venir plus tard).
 *
 * CRÉATION
 * - seul le PASSAGER de la réservation peut déposer un avis (403 pour le conducteur et pour toute autre personne)
 * - la réservation doit être `completed` (422) ;
 * - l'auteur est l'utilisateur connecté et le destinataire (`reviewedUser`) est le conducteur du trajet, DÉDUIT :
 *   le client ne le choisit jamais ;
 * - un seul avis par réservation (422) : la contrainte d'unicité `(booking_id, author_id)` porte sur le couple
 *   réservation / auteur, et l'auteur étant toujours le passager, cela revient à un avis par réservation.
 *
 * L'ordre des contrôles est voulu : le DROIT est vérifié avant l'ÉTAT de la réservation. Une personne qui n'est pas
 * le passager reçoit un 403 quel que soit l'état, et n'apprend donc rien sur une réservation qui ne la concerne pas.
 *
 * NOTE MOYENNE : `User::$ratingAverage` et `User::$ratingCount` sont des valeurs dénormalisées, recalculées ici après
 * chaque création ou modification d'avis, dans la même transaction que l'avis. Cela évite un calcul d'agrégat à
 * chaque affichage d'un conducteur (par exemple dans une liste de trajets). Seuls les conducteurs reçoivent des avis :
 * la note d'un utilisateur qui n'a jamais conduit reste `null`. Si des avis étaient un jour modifiés hors de cette
 * classe, il faudrait relancer ce recalcul.
 *
 * NOTIFICATION : le conducteur reçoit un `new_review` à la création de l'avis (pas lors d'une modification).
 *
 * Câblage (`config/services.yaml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persist_processor`.
 *
 * @implements ProcessorInterface<Review, Review>
 */
final readonly class ReviewProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $processor
     * @param Security $security
     * @param EntityManagerInterface $entityManager
     * @param NotificationService $notifications
     */
    public function __construct(
        private ProcessorInterface $processor,
        private Security $security,
        private EntityManagerInterface $entityManager,
        private NotificationService $notifications,
    ) {
    }

    /**
     * @param mixed $data
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @throws AccessDeniedHttpException 403 : l'utilisateur n'est pas le passager de la réservation
     * @throws UnprocessableEntityHttpException 422 : réservation non terminée, ou avis déjà déposé
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Review
    {
        $user = $this->security->getUser();
        if (!$data instanceof Review || !$user instanceof User) {
            throw new \LogicException('Un avis et un utilisateur authentifié sont requis.');
        }

        return $this->entityManager->wrapInTransaction(
            function () use ($data, $operation, $user, $uriVariables, $context): Review {
                $isCreation = $operation instanceof Post;
                if ($isCreation) {
                    $this->prepareCreation($data, $user);
                }

                $review = $this->processor->process($data, $operation, $uriVariables, $context);

                // L'avis est enregistré : la requête d'agrégat qui suit le prend en compte.
                $this->refreshRating($review->getReviewedUser());
                if ($isCreation) {
                    $this->notifications->newReview($review);
                }
                $this->entityManager->flush();

                return $review;
            }
        );
    }

    /**
     * Contrôle un nouvel avis et en déduit l'auteur et le destinataire (le conducteur du trajet).
     *
     * @throws AccessDeniedHttpException        l'utilisateur n'est pas le passager de la réservation
     * @throws UnprocessableEntityHttpException réservation non terminée, ou avis déjà déposé
     */
    private function prepareCreation(Review $review, User $user): void
    {
        $booking = $review->getBooking();

        // Seul le passager évalue, et il évalue le conducteur. Le droit est vérifié AVANT l'état de la réservation.
        if ($booking->getPassenger()?->getId() !== $user->getId()) {
            throw new AccessDeniedHttpException('Seul le passager de la réservation peut déposer un avis.');
        }
        if (BookingStatus::COMPLETED !== $booking->getStatus()) {
            throw new UnprocessableEntityHttpException('Seule une réservation terminée peut être évaluée.');
        }

        $alreadyReviewed = (int) $this->entityManager->createQuery(
            'SELECT COUNT(r.id) FROM ' . Review::class . ' r WHERE r.booking = :booking AND r.author = :author'
        )
            ->setParameter('booking', $booking)
            ->setParameter('author', $user)
            ->getSingleScalarResult();
        if ($alreadyReviewed > 0) {
            throw new UnprocessableEntityHttpException('Vous avez déjà évalué cette réservation.');
        }

        $review->setAuthor($user);
        $review->setReviewedUser($booking->getTrip()->getDriver());
    }

    /**
     * Recalcule la note moyenne (2 décimales) et le nombre d'avis reçus par un utilisateur.
     * Sans aucun avis, la moyenne est `null`.
     */
    private function refreshRating(User $user): void
    {
        $row = $this->entityManager->createQuery(
            'SELECT AVG(r.rating) AS average, COUNT(r.id) AS total
                FROM ' . Review::class . ' r WHERE r.reviewedUser = :user'
        )
            ->setParameter('user', $user)
            ->getSingleResult();

        $count = (int) $row['total'];
        $user->setRatingCount($count);
        $user->setRatingAverage(
            $count > 0
                ? number_format((float) $row['average'], 2, '.', '')
                : null
        );
    }
}
