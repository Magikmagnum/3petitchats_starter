<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\Drapeau;
use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\Recommandation;
use App\Service\Nutrition\DTO\Score;
use App\Service\Nutrition\Enum\Gravite;

class RecommendationGenerator
{
    public function __construct(
        private readonly RationCalculator $rationCalculator,
    ) {
    }

    /**
     * Génère le top 3 des recommandations (RG-170 → RG-174).
     *
     * @param array<array{aliment: ProfilAliment, score: Score, me: float, drapeaux: Drapeau[]}> $classés
     * @param Drapeau[] $drapeauxActuel
     * @return Recommandation[]
     */
    public function generer(
        array $classés,
        Score $scoreActuel,
        ProfilAliment $alimentActuel,
        float $mer,
        ProfilChat $chat,
        array $drapeauxActuel = []
    ): array {
        $recommandations = [];
        $nb              = 0;

        foreach ($classés as $item) {
            if ($nb >= 3) {
                break;
            }

            // RG-171 : seulement si score strictement supérieur
            if ($item['score']->global <= $scoreActuel->global) {
                continue;
            }

            // RG-163 : ne pas classer devant l'actuel un aliment de score ≤
            // (déjà filtré ci-dessus)

            $gains  = $this->calculerGains($item, $alimentActuel, $drapeauxActuel, $mer);
            $ration = $this->rationCalculator->calculer($mer, $item['me'], $chat);

            $recommandations[] = new Recommandation(
                alimentId: $item['aliment']->id,
                score: $item['score']->global,
                rationGJ: $ration->grammeParJour,
                gains: $gains,
                meilleurQueActuel: true
            );
            ++$nb;
        }

        return $recommandations;
    }

    /**
     * @param array{aliment: ProfilAliment, score: Score, me: float, drapeaux: Drapeau[]} $item
     * @param Drapeau[] $drapeauxActuel
     * @return string[]
     */
    private function calculerGains(
        array $item,
        ProfilAliment $alimentActuel,
        array $drapeauxActuel,
        float $mer
    ): array {
        $gains    = [];
        $candidat = $item['aliment'];
        $h        = $candidat->humidite;
        $hActuel  = $alimentActuel->humidite;

        // Protéines DM
        $protCandDM  = ($h < 100.0) ? $candidat->proteines * 100.0 / (100.0 - $h) : 0.0;
        $protActDM   = ($hActuel < 100.0) ? $alimentActuel->proteines * 100.0 / (100.0 - $hActuel) : 0.0;
        if ($protCandDM - $protActDM >= 2.0) {
            $gains[] = sprintf('+%.0f %% protéines (DM)', $protCandDM - $protActDM);
        }

        // Énergie mieux ajustée
        $meActuel    = ($hActuel < 100.0)
            ? 3.5 * $alimentActuel->proteines + 8.5 * $alimentActuel->lipides
                + 3.5 * max(0.0, 100.0 - $alimentActuel->proteines - $alimentActuel->lipides
                    - $alimentActuel->fibres - $alimentActuel->cendres - $hActuel)
            : 0.0;
        $rationCible = ($mer > 0.0) ? $mer * 100.0 / $mer : 55.0; // simplification
        if ($mer > 0.0 && $meActuel > 0.0) {
            $ecartCand   = abs($item['me'] - $mer);
            $ecartActuel = abs($meActuel - $mer);
            if ($ecartCand < $ecartActuel) {
                $gains[] = 'énergie mieux ajustée au besoin';
            }
        }

        // Carences critiques corrigées
        $nutrimentsCritiquesActuel = [];
        foreach ($drapeauxActuel as $d) {
            if ($d->gravite === Gravite::CRITIQUE) {
                $nutrimentsCritiquesActuel[] = $d->nutriment;
            }
        }

        if (!empty($nutrimentsCritiquesActuel)) {
            $nutrimentsRestants = [];
            foreach ($item['drapeaux'] as $d) {
                if ($d->gravite === Gravite::CRITIQUE) {
                    $nutrimentsRestants[] = $d->nutriment;
                }
            }
            $corrigés = array_diff($nutrimentsCritiquesActuel, $nutrimentsRestants);
            foreach ($corrigés as $n) {
                $gains[] = 'corrige ' . $n;
            }
        }

        // Prix
        if ($candidat->prix < $alimentActuel->prix) {
            $gains[] = sprintf('moins cher (−%.2f €/kg)', $alimentActuel->prix - $candidat->prix);
        }

        return $gains;
    }
}
