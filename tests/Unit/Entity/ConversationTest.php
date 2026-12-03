<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Conversation;
use App\Entity\User;
use App\Tests\Unit\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;

final class ConversationTest extends TestCase
{
    use EntityFactoryTrait;

    public function testDriverAndPassengerAreParticipants(): void
    {
        $driver = $this->createUser(1);
        $passenger = $this->createUser(2);
        $conversation = new Conversation()
            ->setDriver($driver)
            ->setPassenger($passenger);
        self::assertTrue($conversation->hasParticipant($driver));
        self::assertTrue($conversation->hasParticipant($passenger));
    }

    public function testAnotherUserIsNotAParticipant(): void
    {
        $conversation = new Conversation()
            ->setDriver($this->createUser(1))
            ->setPassenger($this->createUser(2));

        self::assertFalse($conversation->hasParticipant($this->createUser(3)));
    }

    public function testUnsavedUserIsNeverAParticipant(): void
    {
        $conversation = new Conversation()
            ->setDriver(new User())
            ->setPassenger(new User());

        self::assertFalse($conversation->hasParticipant(new User()));
    }

    public function testLastMessageDateStartsAtCreationDate(): void
    {
        $conversation = new Conversation();

        self::assertSame($conversation->getCreatedAt(), $conversation->getLastMessageAt());
    }
}
