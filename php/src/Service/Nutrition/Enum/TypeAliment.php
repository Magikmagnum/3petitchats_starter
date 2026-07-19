<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum TypeAliment: string
{
    case CROQUETTE = 'CROQUETTE';
    case PATEE     = 'PATEE';
    case MIXTE     = 'MIXTE';
}
