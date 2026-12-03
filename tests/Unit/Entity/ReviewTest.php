<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Review;
use App\Tests\Unit\EntityFactoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ReviewTest extends TestCase
{
    use EntityFactoryTrait;

    public function testNewReviewIsEmpty(): void
    {
        $review = new Review();

        self::assertNull($review->getBooking());
        self::assertNull($review->getAuthor());
        self::assertNull($review->getReviewedUser());
        self::assertNull($review->getRating());
        self::assertNull($review->getComment());
    }

    public function testAccessorsStoreTheirValues(): void
    {
        $driver = $this->createUser(1, 'Alice');
        $passenger = $this->createUser(2, 'Claire');
        $booking = $this->createBooking($this->createTrip($driver), $passenger);

        $review = new Review()
            ->setBooking($booking)
            ->setAuthor($passenger)
            ->setReviewedUser($driver)
            ->setRating(5)
            ->setComment('Trajet agréable, conducteur ponctuel.');

        self::assertSame($booking, $review->getBooking());
        self::assertSame($passenger, $review->getAuthor());
        self::assertSame($driver, $review->getReviewedUser());
        self::assertSame(5, $review->getRating());
        self::assertSame('Trajet agréable, conducteur ponctuel.', $review->getComment());
    }

    public function testCommentIsOptional(): void
    {
        $review = new Review()->setRating(4)->setComment('Bien.');

        $review->setComment(null);

        self::assertNull($review->getComment());
        self::assertCount(0, $this->validator()->validateProperty($review, 'comment'));
    }

    /**
     * @return iterable<string, array{int, int}> note, nombre de violations attendues
     */
    public static function ratingProvider(): iterable
    {
        yield 'zéro' => [0, 1];
        yield 'une étoile (minimum)' => [1, 0];
        yield 'trois étoiles' => [3, 0];
        yield 'cinq étoiles (maximum)' => [5, 0];
        yield 'six étoiles' => [6, 1];
        yield 'note négative' => [-2, 1];
    }

    #[DataProvider('ratingProvider')]
    public function testRatingMustBeBetweenOneAndFive(int $rating, int $expectedViolations): void
    {
        $review = new Review()->setRating($rating);

        $violations = $this->validator()->validateProperty($review, 'rating');

        self::assertCount($expectedViolations, $violations);
    }

    public function testRatingIsRequired(): void
    {
        $violations = $this->validator()->validateProperty(new Review(), 'rating');

        self::assertCount(1, $violations);
    }

    public function testBookingIsRequired(): void
    {
        $violations = $this->validator()->validateProperty(new Review(), 'booking');

        self::assertCount(1, $violations);
    }

    public function testCommentIsLimitedToOneThousandCharacters(): void
    {
        $atLimit = new Review()->setComment(str_repeat('a', 1000));
        $tooLong = new Review()->setComment(str_repeat('a', 1001));

        self::assertCount(0, $this->validator()->validateProperty($atLimit, 'comment'));
        self::assertCount(1, $this->validator()->validateProperty($tooLong, 'comment'));
    }

    private function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }
}
