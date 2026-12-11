<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Hache le mot de passe d'un utilisateur avant son enregistrement.
 *
 * Opérations concernées (déclarées dans `User` via `processor: UserPasswordHasher::class`) :
 * - `POST /api/users` : inscription
 * - `PATCH /api/users/{id}` : modification du profil, dont éventuellement le mot de passe
 *
 * Fonctionnement :
 * 1. le client envoie son mot de passe en clair dans `User::$plainPassword`, une propriété non persistée
 * 2. ce processor le transforme en hash (algorithme défini par `security.password_hashers`) et le stocke dans
 * `User::$password`, la seule valeur écrite en base
 * 3. il efface ensuite le mot de passe en clair pour qu'il ne survive pas en mémoire
 * 4. il délègue l'enregistrement au processor de persistance de doctrine
 *
 * Si aucun `plainPassword` n'est fourni (par exemple un PATCH qui ne change que le prénom), le hash existant est
 * conservé
 *
 * Câblage (`config/services.yml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persit_processor`,
 * injecté dans `$processor` grâce à un `bind`
 *
 * @implements ProcessorInterface<User, User>
 */
final readonly class UserProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $processor
     * @param UserPasswordHasherInterface $hasher
     */
    public function __construct(
        private ProcessorInterface $processor,
        private UserPasswordHasherInterface $hasher
    ) {
    }

    /**
     * @param mixed $data l'utilisateur désérialisé et validé (instance de User)
     * @param Operation $operation
     * @param array<string, mixed> $uriVariables  variables de l'url (inutilisées ici)
     * @param array<string, mixed> $context contexte API plaftorm, transmis tel que au processor décoré
     * @return User
     * @throws \Throwable
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): User
    {
        if ($data->getPlainPassword() !== null) {
            $data->setPassword(
                $this->hasher->hashPassword($data, $data->getPlainPassword())
            );
            $data->setPlainPassword(null);
        }
        return $this->processor->process($data, $operation, $uriVariables, $context);
    }
}
