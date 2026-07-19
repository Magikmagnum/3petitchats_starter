<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum Stade: string
{
    case CHATON = 'CHATON';
    case ADULTE = 'ADULTE';
    case SENIOR = 'SENIOR';
    case TOUS   = 'TOUS';
}
