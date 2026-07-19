<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

class Score
{
    /**
     * @param string[] $raisons
     */
    public function __construct(
        public readonly int $global,
        public readonly int $energetique,
        public readonly int $nutritionnel,
        public readonly int $stade,
        public readonly bool $bloque,
        public readonly array $raisons,
    ) {
    }
}
