<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum Objectif: string
{
    case MAINTIEN = 'MAINTIEN';
    case PERTE    = 'PERTE';
    case PRISE    = 'PRISE';
}
