<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\ValidationReport;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Sexe;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\StatutReproducteur;
use App\Service\Nutrition\Enum\TypeAliment;

class Validator
{
    public function validate(ProfilChat $chat, ProfilAliment $aliment): ValidationReport
    {
        $report = new ValidationReport();

        // RG-010
        if ($chat->poidsActuelKg < 0.3 || $chat->poidsActuelKg > 15.0) {
            $report->addRejet('Poids hors plage physiologique (0.3–15.0 kg)');
        }

        // RG-011
        if ($chat->bcs < 1 || $chat->bcs > 9) {
            $report->addRejet('BCS hors échelle WSAVA (1–9)');
        }

        // RG-012
        if ($chat->ageMois < 1 || $chat->ageMois > 360) {
            $report->addRejet('Âge hors plage (1–360 mois)');
        }

        // RG-014 : état physiologique GESTATION/LACTATION impossible chez un mâle
        if ($chat->sexe === Sexe::M && $chat->etatPhysio !== EtatPhysio::AUCUN) {
            $report->addRejet('Incohérence sexe/état physiologique : un mâle ne peut être en gestation ou lactation');
        }

        // RG-015 : stérilisé + état physio non-AUCUN
        if ($chat->statutReproducteur === StatutReproducteur::STERILISE && $chat->etatPhysio !== EtatPhysio::AUCUN) {
            $report->addRejet('Incohérence stérilisation/état physiologique');
        }

        // RG-016 : aliment sans protéines
        if ($aliment->proteines <= 0.0) {
            $report->addRejet('Aliment sans protéines invalide (RG-016)');
        }

        // RG-017 : somme > 100 %
        $somme = $aliment->proteines + $aliment->lipides + $aliment->fibres
            + $aliment->humidite + $aliment->cendres;
        if ($somme > 100.0) {
            $report->addRejet(sprintf('Analyse nutritionnelle incohérente : somme %.1f %% > 100 %%', $somme));
        }

        // RG-018 : humidité > 20 % pour une croquette
        if ($aliment->humidite > 20.0 && $aliment->type === TypeAliment::CROQUETTE) {
            $report->addAvertissement('Humidité > 20 % pour une croquette (possible erreur de saisie)');
        }

        // RG-020 : taurine manquante
        if ($aliment->taurine === null) {
            $report->addAvertissement('Taurine non déclarée – donnée manquante critique, orientation possible');
        }

        // RG-021 : nbChatons ignoré si pas LACTATION (pas de rejet, juste ignoré)

        // RG-022 : poids atypique pour la race
        if ($chat->poidsActuelKg < 0.5 * $chat->poidsRefMin
            || $chat->poidsActuelKg > 2.0 * $chat->poidsRefMax) {
            $report->addAvertissement('Poids atypique pour la race déclarée');
        }

        return $report;
    }

    /**
     * RG-040 : correction du stade de vie selon l'âge.
     */
    public function corrigerStade(int $ageMois): Stade
    {
        if ($ageMois < 12) {
            return Stade::CHATON;
        }

        if ($ageMois >= 132) {
            return Stade::SENIOR;
        }

        return Stade::ADULTE;
    }
}
