<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Conversation;
use App\Entity\Enum\Method\PaymentMethod;
use App\Entity\Enum\Status\BookingStatus;
use App\Entity\Enum\Status\PaymentStatus;
use App\Entity\Enum\Status\TripStatus;
use App\Entity\Enum\Status\UserStatus;
use App\Entity\Enum\Type\NotificationType;
use App\Entity\Enum\Type\VehicleType;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Payment;
use App\Entity\Review;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserFixtures extends Fixture
{
    /** Mot de passe de tous les comptes de test */
    public const PASSWORD = 'password';

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        // --- Utilisateurs --------------------------------------------------
        $admin = $this->createUser(
            $manager,
            'admin@apiplatform.test',
            'Admin',
            'Admin',
            '0000000000',
            ['ROLE_ADMIN']
        );
        $alice = $this->createUser(
            $manager,
            'alice@apiplatform.test',
            'Alice',
            'Martin',
            '0611111111'
        );
        $bob = $this->createUser(
            $manager,
            'bob@apiplatform.test',
            'Bob',
            'Durand',
            '0622222222'
        );
        $claire = $this->createUser(
            $manager,
            'claire@apiplatform.test',
            'Claire',
            'Petit',
            '0633333333'
        );
        $david = $this->createUser(
            $manager,
            'david@apiplatform.test',
            'David',
            'Moreau',
            '0644444444'
        );
        $emma = $this->createUser(
            $manager,
            'emma@apiplatform.test',
            'Emma',
            'Leroy',
            '0655555555'
        );
        $this->createUser(
            $manager,
            'banned@apiplatform.test',
            'Banni',
            'Test',
            '0666666666',
            [],
            UserStatus::BANNED
        );

        $manager->flush();
    }

    /**
     * @param string $email
     * @param string $firstName
     * @param string $lastName
     * @param string $phone
     * @param list<string> $roles
     * @param UserStatus $status
     * @return User
     */
    private function createUser(
        ObjectManager $manager,
        string $email,
        string $firstName,
        string $lastName,
        string $phone,
        array $roles = [],
        UserStatus $status = UserStatus::ACTIVE
    ): User {
        $user = new User()
            ->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setPhoneNumber($phone)
            ->setRoles($roles)
            ->setStatus($status)
            ->setIsVerified(true);
        $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
        $manager->persist($user);
        $this->addReference('user_' . strtolower($firstName), $user);
        return $user;
    }
}
