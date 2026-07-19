<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

class Ration
{
    public function __construct(
        public readonly float $grammeParJour,
        public readonly int $nbRepas,
        public readonly float $portionParRepas,
    ) {
    }
}
