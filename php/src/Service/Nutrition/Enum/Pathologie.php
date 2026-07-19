<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum Pathologie: string
{
    case RENALE        = 'RENALE';
    case DIABETE       = 'DIABETE';
    case URINAIRE      = 'URINAIRE';
    case OBESITE       = 'OBESITE';
    case ALLERGIE      = 'ALLERGIE';
    case HYPERTHYROIDIE = 'HYPERTHYROIDIE';
    case CARDIAQUE     = 'CARDIAQUE';
    case DIGESTIVE     = 'DIGESTIVE';
    case AUTRE         = 'AUTRE';
}
