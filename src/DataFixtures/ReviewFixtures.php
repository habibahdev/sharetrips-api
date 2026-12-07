<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class ReviewFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [BookingFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        /** @var Booking $bookingDone */
        $bookingDone = $this->getReference('booking_done', Booking::class);

        /** @var User $claire */
        $claire = $this->getReference('user_claire', User::class);

        /** @var User $alice */
        $alice = $this->getReference('user_alice', User::class);

        $reviewForAlice = $this->createReview(
            $manager,
            $bookingDone,
            $claire,
            $alice,
            5,
            'Trajet agréable, conducteur ponctuel.',
            'review_for_alice'
        );

        $reviewForClaire = $this->createReview(
            $manager,
            $bookingDone,
            $alice,
            $claire,
            4,
            'Passagère sympathique et ponctuelle.',
            'review_for_claire'
        );

        $this->applyRatings([
            $reviewForAlice,
            $reviewForClaire,
        ]);

        $manager->flush();
    }

    private function createReview(
        ObjectManager $manager,
        Booking $booking,
        User $author,
        User $reviewedUser,
        int $rating,
        string $comment,
        string $reference
    ): Review {
        $review = new Review()
            ->setBooking($booking)
            ->setAuthor($author)
            ->setReviewedUser($reviewedUser)
            ->setRating($rating)
            ->setComment($comment);

        $manager->persist($review);

        $this->addReference($reference, $review);

        return $review;
    }

    /**
     * Met à jour la note moyenne et le nombre d'avis de chaque utilisateur.
     *
     * @param Review[] $reviews
     */
    private function applyRatings(array $reviews): void
    {
        $ratingsByUser = [];

        foreach ($reviews as $review) {
            $userId = spl_object_id($review->getReviewedUser());

            $ratingsByUser[$userId]['user'] = $review->getReviewedUser();

            $ratingsByUser[$userId]['ratings'][] = $review->getRating();
        }

        foreach ($ratingsByUser as $row) {
            $ratings = $row['ratings'];
            $count = count($ratings);

            $average = number_format(
                array_sum($ratings) / $count,
                2,
                '.',
                ''
            );

            $row['user']
                ->setRatingCount($count)
                ->setRatingAverage($average);
        }
    }
}
