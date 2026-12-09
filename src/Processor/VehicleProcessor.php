<?php

namespace App\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\User;
use App\Entity\Vehicle;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Affecte automatiquement le propriétaire d'un véhicule lors de sa création.
 *
 * Opération concernée (déclarée dans `Vehicle` via `processor`: VehicleProcessor::class`) :
 * - `POST /api/vehicles`
 *
 * Le client ne choisit jamais le propriétaire : la propriété `owner` n'appartient à aucun groupe de désérialisation
 * (`vehicle:write`), donc une valeur envoyée est ignorée, et ce processor la renseigne avec l'utilisateur authentifié.
 * C'est ce qui empêche de créer un véhicule au nom de quelqu'un d'autre.
 *
 * Seules les créations sont concernées : un `PATCH` laisse le propriétaire inchangé
 *
 * Les autres règles ne sont pas ici : l'unicité de la plaque et les bornes du nombre de places sont des contraintes de
 * validation de l'entité évaluées avant ce processor
 *
 * Câblage (`config/services.yml`) : `$processor` reçoit `api_platform.doctrine.orm.state.persit_processor`
 *
 * @implements ProcessorInterface<Vehicle, Vehicle>
 */
final readonly class VehicleProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<mixed, mixed> $processor
     * @param Security $security
     */
    public function __construct(
        private ProcessorInterface $processor,
        private Security $security
    ) {
    }

    /**
     * @param mixed $data le véhicule désérialisé et validé
     * @param Operation $operation
     * @param array<string, mixed> $uriVariables variables de l'url (inutilisées ici)
     * @param array<string, mixed> $context contexte api platform, transmis tel quel au processor décoré
     * @return Vehicle
     * @throws \Throwable si aucun utilisateur n'est authentifié (ne doit pas arriver : la route exige un jeton)
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Vehicle
    {
        if ($operation instanceof Post && $data instanceof Vehicle) {
            $user = $this->security->getUser();
            if (!$user instanceof User) {
                throw new \LogicException('Un utilisateur authentifié est requis');
            }
            $data->setOwner($user);
        }
        return $this->processor->process($data, $operation, $uriVariables, $context);
    }
}
