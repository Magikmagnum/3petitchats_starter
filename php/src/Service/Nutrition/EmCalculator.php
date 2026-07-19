<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\ProfilAliment;

class EmCalculator
{
    /**
     * Calcule l'énergie métabolisable (kcal/100 g) selon RG-070 → RG-073.
     *
     * Priorité :
     *   1. energieDeclaree du fabricant si présente et plausible (±15 % vs Atwater)
     *   2. Atwater modifié FEDIAF (C-030) : 3.5×prot + 8.5×lip + 3.5×ENA
     */
    public function calculer(ProfilAliment $aliment): float
    {
        $atwater = $this->calculerAtwater($aliment);

        if ($aliment->energieDeclaree !== null && $aliment->energieDeclaree > 0.0) {
            $ecart = abs($aliment->energieDeclaree - $atwater) / $atwater;
            if ($ecart <= 0.15) {
                return $aliment->energieDeclaree;
            }
            // RG-073 : écart > 15 % → retenir Atwater (avertissement logué en amont)
        }

        return $atwater;
    }

    /**
     * Calcule uniquement la valeur Atwater modifiée (sans priorité energieDeclaree).
     *
     * Utile pour les tests unitaires et la vérification de plausibilité.
     *
     * @throws \InvalidArgumentException si ENA < 0 (RG-072)
     */
    public function calculerAtwater(ProfilAliment $aliment): float
    {
        $ena = 100.0
            - $aliment->proteines
            - $aliment->lipides
            - $aliment->fibres
            - $aliment->cendres
            - $aliment->humidite;

        if ($ena < 0.0) {
            throw new \InvalidArgumentException(
                'ENA négatif : analyse incohérente (RG-072). ' .
                'Vérifier que la somme des nutriments ne dépasse pas 100 %.'
            );
        }

        return 3.5 * $aliment->proteines + 8.5 * $aliment->lipides + 3.5 * $ena;
    }
}
