<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum Activite: string
{
    case INACTIF = 'INACTIF';
    case MODERE  = 'MODERE';
    case ACTIF   = 'ACTIF';
}
