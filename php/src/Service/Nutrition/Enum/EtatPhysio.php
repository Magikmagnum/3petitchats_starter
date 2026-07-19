<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum EtatPhysio: string
{
    case AUCUN     = 'AUCUN';
    case GESTATION = 'GESTATION';
    case LACTATION = 'LACTATION';
}
