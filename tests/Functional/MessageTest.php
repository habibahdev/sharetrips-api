<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class MessageTest extends AbstractApiTestCase
{
    /**
     * Seuls les deux participants voient une conversation, y compris pour un admin.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function visibleConversationsProvider(): iterable
    {
        yield 'Claire' => [self::CLAIRE, 1];
        yield 'Alice' => [self::ALICE, 1];
        yield 'David' => [self::DAVID, 1];
        yield 'Bob' => [self::BOB, 1];
        yield 'Emma (aucune)' => [self::EMMA, 0];
        yield 'admin (non participant)' => [self::ADMIN, 0];
    }

    #[DataProvider('visibleConversationsProvider')]
    public function testConversationListIsFilteredByParticipation(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/conversations', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    /**
     * Les messages supprimés (soft delete) ne comptent pas.
     *
     * @return iterable<string, array{string, int}>
     */
    public static function visibleMessagesProvider(): iterable
    {
        yield 'Claire' => [self::CLAIRE, 3];
        yield 'Alice' => [self::ALICE, 3];
        yield 'David' => [self::DAVID, 1];
        yield 'Bob' => [self::BOB, 1];
        yield 'Emma' => [self::EMMA, 0];
        yield 'admin' => [self::ADMIN, 0];
    }

    #[DataProvider('visibleMessagesProvider')]
    public function testMessageListIsFilteredByParticipation(string $as, int $expected): void
    {
        $response = $this->api('GET', '/api/messages', $as);

        $this->assertStatus(200, $response);
        self::assertSame($expected, $this->totalItems($response));
    }

    public function testMessagesAreListedNewestFirstAndDeletedOnesAreHidden(): void
    {
        $conversation = $this->conversationOf(self::CLAIRE);

        $response = $this->api('GET', $conversation['@id'].'/messages', self::CLAIRE);

        $this->assertStatus(200, $response);
        self::assertSame(
            [
                'Parfait, merci ! À dans 5 jours.',
                'Bonjour Claire, oui pas de souci !',
                'Bonjour, je peux emporter une valise cabine ?',
            ],
            array_column($this->members($response), 'content'),
        );
    }

    public function testOutsidersCannotAccessAConversation(): void
    {
        $conversation = $this->conversationOf(self::CLAIRE);

        $this->assertStatus(403, $this->api('GET', $conversation['@id'], self::EMMA));
        $this->assertStatus(403, $this->api('POST', '/api/messages', self::EMMA, [
            'json' => ['conversation' => $conversation['@id'], 'content' => 'Je m\'invite.'],
        ]));

        $messages = $this->api('GET', $conversation['@id'].'/messages', self::EMMA);
        $this->assertStatus(200, $messages);
        self::assertSame(0, $this->totalItems($messages));
    }

    public function testAPassengerCanStartOneConversationPerTrip(): void
    {
        $trip = $this->tripBetween(self::EMMA, 'Caen', 'Rouen');

        $response = $this->api('POST', '/api/conversations', self::EMMA, ['json' => ['trip' => $trip['@id']]]);

        $this->assertStatus(201, $response);
        $data = $response->toArray();
        self::assertSame('Emma', $data['passenger']['firstName']);
        self::assertSame('Bob', $data['driver']['firstName']);

        $this->assertStatus(422, $this->api('POST', '/api/conversations', self::EMMA, ['json' => ['trip' => $trip['@id']]]));
    }

    public function testTheDriverCannotStartAConversationOnHisOwnTrip(): void
    {
        $trip = $this->tripBetween(self::BOB, 'Caen', 'Rouen');

        $this->assertStatus(422, $this->api('POST', '/api/conversations', self::BOB, ['json' => ['trip' => $trip['@id']]]));
    }

    public function testNoConversationCanBeStartedOnACancelledTrip(): void
    {
        $cancelled = $this->tripBetween(self::ADMIN, 'Rouen', 'Caen');

        $this->assertStatus(422, $this->api('POST', '/api/conversations', self::ADMIN, ['json' => ['trip' => $cancelled['@id']]]));
    }

    public function testMessagesNotifyTheRecipientOnlyOnceAndSortConversations(): void
    {
        $trip = $this->tripBetween(self::EMMA, 'Caen', 'Rouen');
        $conversation = $this->api('POST', '/api/conversations', self::EMMA, ['json' => ['trip' => $trip['@id']]]);
        $this->assertStatus(201, $conversation);
        $conversationIri = $conversation->toArray()['@id'];
        $before = $this->countNotifications(self::BOB, 'new_message');

        $first = $this->api('POST', '/api/messages', self::EMMA, ['json' => [
            'conversation' => $conversationIri,
            'content' => 'Bonjour, ce trajet m\'intéresse.',
            'sender' => $this->userIri(self::BOB), // ignoré : l'expéditeur est l'utilisateur connecté
        ]]);

        $this->assertStatus(201, $first);
        self::assertSame('Emma', $first->toArray()['sender']['firstName']);
        self::assertFalse($first->toArray()['isRead']);
        self::assertSame($before + 1, $this->countNotifications(self::BOB, 'new_message'));

        // Un second message ne crée pas de notification tant que la première n'est pas lue.
        $this->assertStatus(201, $this->api('POST', '/api/messages', self::EMMA, [
            'json' => ['conversation' => $conversationIri, 'content' => 'Y a-t-il de la place pour un vélo ?'],
        ]));
        self::assertSame($before + 1, $this->countNotifications(self::BOB, 'new_message'));

        // La conversation la plus récemment active arrive en premier.
        $conversations = $this->members($this->api('GET', '/api/conversations', self::BOB));
        self::assertSame(
            ['Emma', 'David'],
            array_map(static fn (array $c): string => $c['passenger']['firstName'], $conversations),
        );
    }

    public function testOnlyTheRecipientCanMarkAMessageAsRead(): void
    {
        $unread = $this->findMember('/api/messages', self::ALICE, ['isRead' => false]);

        // Claire en est l'expéditrice.
        $this->assertStatus(403, $this->api('PATCH', $unread['@id'], self::CLAIRE, ['json' => ['isRead' => true]]));

        $response = $this->api('PATCH', $unread['@id'], self::ALICE, ['json' => ['isRead' => true]]);
        $this->assertStatus(200, $response);
        self::assertTrue($response->toArray()['isRead']);
        self::assertNotNull($response->toArray()['readAt']);

        // Un message lu ne redevient pas non lu.
        $again = $this->api('PATCH', $unread['@id'], self::ALICE, ['json' => ['isRead' => false]]);
        $this->assertStatus(200, $again);
        self::assertTrue($again->toArray()['isRead']);
    }

    public function testOnlyTheSenderCanDeleteAMessageAndItDisappears(): void
    {
        $message = $this->findMember('/api/messages', self::CLAIRE, ['content' => 'Parfait, merci ! À dans 5 jours.']);

        $this->assertStatus(403, $this->api('DELETE', $message['@id'], self::ALICE));
        $this->assertStatus(204, $this->api('DELETE', $message['@id'], self::CLAIRE));

        $this->assertStatus(404, $this->api('GET', $message['@id'], self::CLAIRE));
        $this->assertStatus(404, $this->api('GET', $message['@id'], self::ALICE));
        self::assertSame(2, $this->totalItems($this->api('GET', '/api/messages', self::CLAIRE)));
    }

    public function testMessageContentIsValidated(): void
    {
        $conversation = $this->conversationOf(self::ALICE);

        foreach (['', str_repeat('a', 2001)] as $content) {
            $response = $this->api('POST', '/api/messages', self::ALICE, [
                'json' => ['conversation' => $conversation['@id'], 'content' => $content],
            ]);

            $this->assertStatus(422, $response);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function conversationOf(string $as): array
    {
        return $this->findMember('/api/conversations', $as, []);
    }
}
