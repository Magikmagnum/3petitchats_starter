<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

class Orientation
{
    /**
     * @param string[] $motifs
     */
    public function __construct(
        public readonly bool $declenchee,
        public readonly string $niveauRisque,
        public readonly string $urgence,
        public readonly string $typePro,
        public readonly array $motifs,
    ) {
    }
}
