<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

use App\Service\Nutrition\Enum\Gravite;

class Drapeau
{
    public function __construct(
        public readonly string $nutriment,
        public readonly ?float $valeur,
        public readonly ?float $seuilMin,
        public readonly ?float $seuilMax,
        public readonly Gravite $gravite,
        public readonly string $message,
        public readonly string $recommandation,
        public readonly bool $orienter,
    ) {
    }
}
