<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Conversation;
use App\Entity\Message;
use App\Tests\Unit\EntityFactoryTrait;
use PHPUnit\Framework\TestCase;

final class MessageTest extends TestCase
{
    use EntityFactoryTrait;

    public function testNewMessageIsUnread(): void
    {
        $message = new Message();

        self::assertFalse($message->isRead());
        self::assertNull($message->getReadAt());
        self::assertNull($message->getDeletedAt());
    }

    public function testOnlyTheOtherParticipantIsTheRecipient(): void
    {
        $driver = $this->createUser(1);
        $passenger = $this->createUser(2);
        $conversation = new Conversation()
            ->setDriver($driver)
            ->setPassenger($passenger);
        $message = new Message()
            ->setSender($passenger)
            ->setContent('Bonjour');
        $conversation->addMessage($message);

        self::assertTrue($message->isRecipient($driver));
        self::assertFalse($message->isRecipient($passenger));
        self::assertFalse($message->isRecipient($this->createUser(3)));
    }

    public function testSettingIsReadMarksTheMessageAsRead(): void
    {
        $message = new Message();

        $message->setIsRead(true);

        self::assertTrue($message->isRead());
        self::assertNotNull($message->getReadAt());
    }

    public function testAReadMessageCannotBecomeUnreadNorChangeIsReadDate(): void
    {
        $message = new Message()->setIsRead(true);
        $readAt = $message->getReadAt();

        $message->setIsRead(false);
        $message->setIsRead(true);

        self::assertTrue($message->isRead());
        self::assertSame($readAt, $message->getReadAt());
    }
}
