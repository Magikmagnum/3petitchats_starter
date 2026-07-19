<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\Ration;
use App\Service\Nutrition\Enum\Pathologie;
use App\Service\Nutrition\Enum\Stade;

class RationCalculator
{
    /**
     * Calcule la ration journalière (RG-080 → RG-083).
     *
     * rationBrute = MER × 100 / ME
     * ration = arrondi au gramme (RG-081)
     */
    public function calculer(float $mer, float $me, ProfilChat $chat): Ration
    {
        $rationBrute = $mer * 100.0 / $me;
        $ration = (float) round($rationBrute);

        $nbRepas = $this->choisirNbRepas($chat);
        $portionParRepas = (float) round($ration / $nbRepas);

        return new Ration($ration, $nbRepas, $portionParRepas);
    }

    private function choisirNbRepas(ProfilChat $chat): int
    {
        // RG-083
        if ($chat->stade === Stade::CHATON) {
            return 4;
        }

        if ($chat->hasPathologie(Pathologie::DIABETE)) {
            return 2;
        }

        return 2;
    }
}
