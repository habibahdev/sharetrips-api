<?php

namespace App\DataFixtures;

use App\Entity\Conversation;
use App\Entity\Trip;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class ConversationFixtures extends Fixture implements DependentFixtureInterface
{
    public function getDependencies(): array
    {
        return [TripFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        /** @var Trip $tripParis */
        $tripParis = $this->getReference('trip_paris', Trip::class);

        /** @var Trip $tripCaen */
        $tripCaen = $this->getReference('trip_caen', Trip::class);

        /** @var User $claire */
        $claire = $this->getReference('user_claire', User::class);

        /** @var User $david */
        $david = $this->getReference('user_david', User::class);

        $this->createConversation(
            $manager,
            $tripParis,
            $claire,
            '-2 days 09:30',
            'conversation_paris'
        );

        $this->createConversation(
            $manager,
            $tripCaen,
            $david,
            '-4 hours',
            'conversation_caen'
        );

        $manager->flush();
    }

    private function createConversation(
        ObjectManager $manager,
        Trip $trip,
        User $passenger,
        string $createdAt,
        string $reference
    ): Conversation {
        $conversation = new Conversation()
            ->setTrip($trip)
            ->setDriver($trip->getDriver())
            ->setPassenger($passenger)
            ->setCreatedAt(new \DateTimeImmutable($createdAt));

        $manager->persist($conversation);

        $this->addReference($reference, $conversation);

        return $conversation;
    }
}
