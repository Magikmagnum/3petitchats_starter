<?php

declare(strict_types=1);

namespace App\Service\Nutrition\Enum;

enum Gravite: string
{
    case INFO     = 'INFO';
    case MINEUR   = 'MINEUR';
    case MAJEUR   = 'MAJEUR';
    case CRITIQUE = 'CRITIQUE';
}
