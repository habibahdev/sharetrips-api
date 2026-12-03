<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Notification;
use PHPUnit\Framework\TestCase;

final class NotificationTest extends TestCase
{
    public function testNewNotificationIsUnread(): void
    {
        $notification = new Notification();

        self::assertFalse($notification->isRead());
        self::assertNull($notification->getReadAt());
        self::assertNotNull($notification->getCreatedAt());
    }

    public function testMarkAsReadSetsTheReadDate(): void
    {
        $notification = new Notification()->markAsRead();

        self::assertTrue($notification->isRead());
        self::assertNotNull($notification->getReadAt());
    }

    public function testSettingIsReadToFalseIsIgnored(): void
    {
        $notification = new Notification()->setIsRead(true);
        $readAt = $notification->getReadAt();

        $notification->setIsRead(false);

        self::assertTrue($notification->isRead());
        self::assertSame($readAt, $notification->getReadAt());
    }
}
