<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Enum\Status\UserStatus;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testNewUserDefaults(): void
    {
        $user = new User();
        self::assertSame(UserStatus::ACTIVE, $user->getStatus());
        self::assertFalse($user->isVerified());
        self::assertSame(0, $user->getRatingCount());
        self::assertNull($user->getRatingAverage());
        self::assertCount(0, $user->getBookings());
        self::assertCount(0, $user->getTrips());
        self::assertCount(0, $user->getVehicles());
    }

    public function testRolesAlwaysContainsRoleUser(): void
    {
        self::assertSame(['ROLE_USER'], new User()->getRoles());
    }

    public function testRolesAreUnique(): void
    {
        $user = new User()->setRoles(['ROLE_USER', 'ROLE_ADMIN', 'ROLE_ADMIN']);
        self::assertSame(['ROLE_USER', 'ROLE_ADMIN'], $user->getRoles());
    }

    public function testUserIdentifierIsTheEmail(): void
    {
        $user = new User()->setEmail('alice@unit.test');
        self::assertSame('alice@unit.test', $user->getUserIdentifier());
    }
}
