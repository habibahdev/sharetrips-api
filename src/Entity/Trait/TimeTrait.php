<?php

namespace App\Entity\Trait;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Ajoute à une entité ses dates de création et de dernière modification.
 * L'entité déclare `use TimeTrait;` et porte l'attribut `#[ORM\HasLifecycleCallbacks]`
 * (sans lui, Doctrine n'appelle pas les méthodes ci-dessous).
 * - `createdAt` est renseignée  à la première insertion (événement `PrePersist`), sauf si elle l'a déjà été
 * - `updatedAt` reste `null` tant que l'entité n'a jamais été modifiée, puis est rafraîchie à chaque `update`
 * (événement `PreUpdate`)
 * Il n'y a volontairement aucun setter : ces dates ne sont jamais fournies par un client
 *
 * Sérialisation : les deux dates appartiennent au groupe `timestamp:read`
 * Une ressource ne les expose que si son contexte de normalisation inclut ce groupe (c'est le cas des réservations,
 * paiements et avis)
 */
trait TimeTrait
{
    /** @var \DateTimeImmutable|null Date de création de la ligne, renseignée par {@see self::initCreatedAt() } */
    #[ORM\Column]
    #[Groups(['timestamp:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    /** @var \DateTimeImmutable|null Date de la dernière modification ; `null` tant que l'entité n'a pas été modifiée */
    #[ORM\Column(nullable: true)]
    #[Groups(['timestamp:read'])]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * Callback Doctrine : date la création juste avant le premier `INSERT`
     *
     * @return void
     */
    #[ORM\PrePersist]
    public function initCreatedAt(): void
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * Callback Doctrine : date la modification juste avant chaque `UPDATE`
     *
     * @return void
     */
    #[ORM\PreUpdate]
    public function touchUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
