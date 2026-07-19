<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

use App\Service\Nutrition\Enum\Activite;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Objectif;
use App\Service\Nutrition\Enum\Pathologie;
use App\Service\Nutrition\Enum\Sexe;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\StatutReproducteur;

class ProfilChat
{
    /**
     * @param Pathologie[] $pathologies
     * @param string[]     $allergenes
     */
    public function __construct(
        public readonly string $race,
        public readonly int $ageMois,
        public readonly Sexe $sexe,
        public readonly float $poidsActuelKg,
        public readonly int $bcs,
        public readonly StatutReproducteur $statutReproducteur,
        public readonly EtatPhysio $etatPhysio,
        public readonly int $nbChatons,
        public readonly Activite $activite,
        public readonly array $pathologies,
        public readonly array $allergenes,
        public readonly Objectif $objectif,
        public readonly ?string $alimentActuelId,
        public readonly ?Stade $stade = null,
        public readonly float $poidsRefMin = 2.0,
        public readonly float $poidsRefMax = 6.0,
    ) {
    }

    public function withStade(Stade $stade): self
    {
        return new self(
            race: $this->race,
            ageMois: $this->ageMois,
            sexe: $this->sexe,
            poidsActuelKg: $this->poidsActuelKg,
            bcs: $this->bcs,
            statutReproducteur: $this->statutReproducteur,
            etatPhysio: $this->etatPhysio,
            nbChatons: $this->nbChatons,
            activite: $this->activite,
            pathologies: $this->pathologies,
            allergenes: $this->allergenes,
            objectif: $this->objectif,
            alimentActuelId: $this->alimentActuelId,
            stade: $stade,
            poidsRefMin: $this->poidsRefMin,
            poidsRefMax: $this->poidsRefMax,
        );
    }

    public function hasPathologie(Pathologie $pathologie): bool
    {
        return in_array($pathologie, $this->pathologies, true);
    }
}
