<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\Enum\Activite;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Objectif;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\StatutReproducteur;

class MerCalculator
{
    /**
     * Calcule le MER (kcal/jour) selon RG-060 → RG-062.
     *
     * MER = FACTEUR × poidsCible^0.67   (C-020 : exposant 0.67 spécifique félin)
     */
    public function calculer(ProfilChat $chat, float $poidsCible): float
    {
        $facteur = $this->choisirFacteur($chat);

        return $facteur * (($poidsCible) ** 0.67);
    }

    /**
     * Table C-021 — évaluation des catégories du haut vers le bas, première correspondance retenue.
     */
    private function choisirFacteur(ProfilChat $chat): float
    {
        // 1. Gestation
        if ($chat->etatPhysio === EtatPhysio::GESTATION) {
            // RG-061 : sans semaine connue → 130
            return 130.0;
        }

        // 2. Lactation
        if ($chat->etatPhysio === EtatPhysio::LACTATION) {
            $n = min($chat->nbChatons, 6);
            return 100.0 * (1.0 + 0.25 * $n);
        }

        // 3. Chaton (croissance)
        if ($chat->stade === Stade::CHATON) {
            if ($chat->ageMois < 4) {
                return 200.0;
            }
            if ($chat->ageMois <= 6) {
                return 150.0;
            }
            return 130.0; // 7–11 mois
        }

        // 4. Obésité (objectif PERTE, BCS ≥ 7)
        if ($chat->objectif === Objectif::PERTE && $chat->bcs >= 7) {
            return 60.0;
        }

        // 5. Maigreur (objectif PRISE, BCS ≤ 3)
        if ($chat->objectif === Objectif::PRISE && $chat->bcs <= 3) {
            return 100.0;
        }

        // 6. Sénior
        if ($chat->stade === Stade::SENIOR) {
            if ($chat->statutReproducteur === StatutReproducteur::STERILISE) {
                return 65.0;
            }
            return 80.0;
        }

        // 7. Adulte
        if ($chat->statutReproducteur === StatutReproducteur::STERILISE) {
            if ($chat->activite === Activite::INACTIF) {
                return 60.0;
            }
            // RG-062 : stérilisé actif ou modéré → 75
            return 75.0;
        }

        // Adulte entier
        return 100.0;
    }
}
