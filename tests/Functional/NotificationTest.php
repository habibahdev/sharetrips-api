<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class NotificationTest extends AbstractApiTestCase
{
    /**
     * Chacun ne voit que ses notifications, y compris l'admin.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function visibleNotificationsProvider(): iterable
    {
        yield 'Alice' => [self::ALICE, 3];
        yield 'Claire' => [self::CLAIRE, 1];
        yield 'David' => [self::DAVID, 1];
        yield 'Bob' => [self::BOB, 1];
        yield 'Emma' => [self::EMMA, 0];
        yield 'admin' => [self::ADMIN, 0];
    }

    #[DataProvider('visibleNotificationsProvider')]
    public function testNotificationListIsLimitedToTheRecipient(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/notifications', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    public function testUnreadAndTypeFilters(): void
    {
        $unread = $this->api('GET', '/api/notifications', self::ALICE, ['query' => ['isRead' => 'false']]);
        self::assertSame(2, $this->totalItems($unread));

        self::assertSame(1, $this->countNotifications(self::ALICE, 'new_review'));
        self::assertSame(0, $this->countNotifications(self::ALICE, 'new_message'));
    }

    public function testANotificationDoesNotExposeItsRecipient(): void
    {
        $notification = $this->findMember('/api/notifications', self::ALICE, ['type' => 'new_review']);

        self::assertSame('Nouvel avis', $notification['title']);
        self::assertSame('review', $notification['relatedEntityType']);
        self::assertFalse($notification['isRead']);
        self::assertArrayNotHasKey('recipient', $notification);
    }

    public function testTheRecipientCanMarkANotificationAsRead(): void
    {
        $notification = $this->findMember('/api/notifications', self::ALICE, ['type' => 'new_review']);

        $response = $this->api('PATCH', $notification['@id'], self::ALICE, ['json' => ['isRead' => true]]);

        $this->assertStatus(200, $response);
        self::assertTrue($response->toArray()['isRead']);
        self::assertNotNull($response->toArray()['readAt']);

        $unread = $this->api('GET', '/api/notifications', self::ALICE, ['query' => ['isRead' => 'false']]);
        self::assertSame(1, $this->totalItems($unread));

        // On ne « dé-lit » pas une notification.
        $again = $this->api('PATCH', $notification['@id'], self::ALICE, ['json' => ['isRead' => false]]);
        self::assertTrue($again->toArray()['isRead']);
    }

    public function testNotificationsOfOthersAreOffLimits(): void
    {
        $notification = $this->findMember('/api/notifications', self::ALICE, ['type' => 'new_review']);

        $this->assertStatus(403, $this->api('GET', $notification['@id'], self::CLAIRE));
        $this->assertStatus(403, $this->api('PATCH', $notification['@id'], self::CLAIRE, ['json' => ['isRead' => true]]));
        $this->assertStatus(403, $this->api('DELETE', $notification['@id'], self::CLAIRE));
    }

    public function testTheRecipientCanDeleteANotification(): void
    {
        $notification = $this->findMember('/api/notifications', self::BOB, ['type' => 'new_message']);

        $this->assertStatus(204, $this->api('DELETE', $notification['@id'], self::BOB));

        self::assertSame(0, $this->totalItems($this->api('GET', '/api/notifications', self::BOB)));
    }

    public function testNotificationsCannotBeCreatedThroughTheApi(): void
    {
        $response = $this->api('POST', '/api/notifications', self::ALICE, ['json' => [
            'type' => 'new_message',
            'title' => 'Faux',
            'message' => 'Notification forgée',
        ]]);

        $this->assertStatus(405, $response);
    }
}
