<?php

namespace App\DataFixtures;

use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class MessageFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [ConversationFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        /** @var Conversation $conversationParis */
        $conversationParis = $this->getReference(
            'conversation_paris',
            Conversation::class
        );

        /** @var Conversation $conversationCaen */
        $conversationCaen = $this->getReference(
            'conversation_caen',
            Conversation::class
        );

        /** @var User $claire */
        $claire = $this->getReference('user_claire', User::class);

        /** @var User $alice */
        $alice = $this->getReference('user_alice', User::class);

        /** @var User $david */
        $david = $this->getReference('user_david', User::class);

        // Conversation Paris

        $this->createMessage(
            $manager,
            $conversationParis,
            $claire,
            'Bonjour, je peux emporter une valise cabine ?',
            '-2 days 10:00',
            true
        );

        $this->createMessage(
            $manager,
            $conversationParis,
            $alice,
            'Bonjour Claire, oui pas de souci !',
            '-2 days 10:20',
            true
        );

        $lastParis = $this->createMessage(
            $manager,
            $conversationParis,
            $claire,
            'Parfait, merci ! À dans 5 jours.',
            '-1 day 18:45'
        );

        // Message supprimé

        $this->createMessage(
            $manager,
            $conversationParis,
            $alice,
            'Message supprimé par erreur.',
            '-1 day 19:00',
            false,
            true
        );

        $conversationParis->setLastMessageAt($lastParis->getCreatedAt());

        // Conversation Caen

        $firstCaen = $this->createMessage(
            $manager,
            $conversationCaen,
            $david,
            'Bonjour, il reste de la place pour deux personnes ?',
            '-3 hours'
        );

        $conversationCaen->setLastMessageAt($firstCaen->getCreatedAt());

        $manager->flush();
    }

    private function createMessage(
        ObjectManager $manager,
        Conversation $conversation,
        User $sender,
        string $content,
        string $sentAt,
        bool $read = false,
        bool $deleted = false
    ): Message {
        $date = new \DateTimeImmutable($sentAt);

        $message = new Message()
            ->setSender($sender)
            ->setContent($content);

        $conversation->addMessage($message);

        $this->forceDate($message, 'createdAt', $date);

        if ($read) {
            $message->markAsRead();

            $this->forceDate(
                $message,
                'readAt',
                $date->modify('+10 minutes')
            );
        }

        if ($deleted) {
            $message->setDeletedAt($date->modify('+1 minute'));
        }

        $manager->persist($message);

        return $message;
    }

    private function forceDate(
        object $entity,
        string $property,
        \DateTimeImmutable $date
    ): void {
        $reflection = new \ReflectionProperty($entity, $property);

        $reflection->setValue($entity, $date);
    }
}
