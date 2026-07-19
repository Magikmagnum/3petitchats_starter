<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\ProfilChat;

class PoidsCibleCalculator
{
    /**
     * Calcule le poids cible en kg (RG-050 → RG-054).
     *
     * C-010 : chaque point BCS au-dessus de 5/9 ≈ +10 % de poids corporel (WSAVA).
     */
    public function calculer(ProfilChat $chat): float
    {
        $bcs = $chat->bcs;
        $poids = $chat->poidsActuelKg;

        if ($bcs >= 4 && $bcs <= 5) {
            // RG-050 : BCS idéal, poids actuel = poids cible
            $poidsCible = $poids;
        } elseif ($bcs >= 6) {
            // RG-051 : surpoids / obésité
            $excess = $bcs - 5;
            $poidsCible = $poids / (1.0 + 0.10 * $excess);
        } else {
            // RG-052 : maigreur (BCS ≤ 3)
            $deficit = 5 - $bcs;
            $poidsCible = $poids * (1.0 + 0.10 * $deficit);
        }

        // RG-053 : borner par les références de race
        return max($chat->poidsRefMin, min($poidsCible, $chat->poidsRefMax));
    }
}
