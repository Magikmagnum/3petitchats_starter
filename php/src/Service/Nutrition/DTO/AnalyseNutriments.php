<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

use App\Service\Nutrition\Enum\Stade;

class AnalyseNutriments
{
    /**
     * @param array<string,float|null> $dm Teneurs converties en matière sèche (DM)
     */
    public function __construct(
        public readonly float $me,
        public readonly array $dm,
        public readonly Stade $stade,
    ) {
    }
}
