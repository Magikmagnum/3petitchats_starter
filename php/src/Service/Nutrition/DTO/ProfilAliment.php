<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\TypeAliment;

class ProfilAliment
{
    /**
     * @param array<string,float> $vitaminesB   B1,B2,B3,B6,B12 en mg/kg
     * @param string[]            $ingredients
     */
    public function __construct(
        public readonly string $id,
        public readonly string $fabricant,
        public readonly TypeAliment $type,
        public readonly Stade $stadeVie,
        public readonly bool $therapeutique,
        public readonly float $proteines,
        public readonly float $lipides,
        public readonly float $fibres,
        public readonly float $humidite,
        public readonly float $cendres,
        public readonly ?float $taurine,
        public readonly float $calcium,
        public readonly float $phosphore,
        public readonly float $sodium,
        public readonly float $potassium,
        public readonly float $magnesium,
        public readonly float $vitamineA,
        public readonly float $vitamineD,
        public readonly float $vitamineE,
        public readonly array $vitaminesB,
        public readonly ?float $energieDeclaree,
        public readonly array $ingredients,
        public readonly float $prix,
    ) {
    }
}
