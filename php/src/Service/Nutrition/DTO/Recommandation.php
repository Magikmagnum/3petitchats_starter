<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

class Recommandation
{
    /**
     * @param string[] $gains
     */
    public function __construct(
        public readonly string $alimentId,
        public readonly int $score,
        public readonly float $rationGJ,
        public readonly array $gains,
        public readonly bool $meilleurQueActuel,
    ) {
    }
}
