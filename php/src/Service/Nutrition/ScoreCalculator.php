<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\Drapeau;
use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\Score;
use App\Service\Nutrition\Enum\Gravite;
use App\Service\Nutrition\Enum\Stade;

class ScoreCalculator
{
    /**
     * Calcule le score 0-100 (RG-130 → RG-149).
     *
     * SE   (0–30) : adéquation énergétique
     * SN   (0–50) : conformité nutritionnelle
     * SST  (0–20) : stade de vie
     *
     * @param Drapeau[] $drapeaux
     */
    public function calculer(
        ProfilAliment $aliment,
        array $drapeaux,
        ProfilChat $chat,
        float $mer,
        float $me,
        bool $prescription = false
    ): Score {
        $raisons = [];
        $bloque  = false;

        // a) Score énergétique SE (0-30) -----------------------------------------------
        $se = $this->scoreEnergetique($mer, $me, $chat);

        // b) Score nutritionnel SN (0-50) -----------------------------------------------
        $sn = 50;
        foreach ($drapeaux as $d) {
            switch ($d->gravite) {
                case Gravite::MINEUR:
                    $sn -= 5;
                    break;
                case Gravite::MAJEUR:
                    $sn -= 15;
                    break;
                case Gravite::CRITIQUE:
                    $sn -= 50;
                    break;
                default:
                    break;
            }
        }
        $sn = max(0, $sn);

        // c) Score stade de vie SST (0-20) -----------------------------------------------
        [$sst, $stadeRaison] = $this->scoreStade($aliment, $chat);
        if ($stadeRaison !== null) {
            $raisons[] = $stadeRaison;
        }

        $global = $se + $sn + $sst;

        // Cas bloquants (RG-140 → RG-143)
        $hasCritique = false;
        foreach ($drapeaux as $d) {
            if ($d->gravite === Gravite::CRITIQUE) {
                $hasCritique = true;
                break;
            }
        }

        if ($hasCritique) {
            // RG-140
            $global = min($global, 40);
            $bloque = true;
            $raisons[] = 'Drapeau CRITIQUE détecté';
        }

        if ($aliment->therapeutique && !$prescription) {
            // RG-141
            $global = min($global, 30);
            $bloque = true;
            $raisons[] = 'Aliment thérapeutique sans prescription';
        }

        if ($this->contientAllergene($aliment, $chat)) {
            // RG-142
            $global = min($global, 20);
            $bloque = true;
            $raisons[] = 'Allergène présent dans les ingrédients';
        }

        if ($sst === 0) {
            // RG-143
            $global = min($global, 50);
        }

        $global = max(0, min(100, $global));

        return new Score($global, $se, $sn, $sst, $bloque, $raisons);
    }

    /**
     * SE (0–30) : adéquation de la densité énergétique au besoin du chat.
     *
     * RG-131/RG-132 : rationCible = 55 g/j pour un adulte 4 kg, mise à l'échelle par MER.
     * ME_ideal = MER × 100 / rationCible
     */
    private function scoreEnergetique(float $mer, float $me, ProfilChat $chat): int
    {
        if ($mer <= 0.0 || $me <= 0.0) {
            return 0;
        }

        // Ration cible de référence : 55 g/j pour MER ≈ 205 kcal/j (adulte 4 kg)
        $rationCibleRef = 55.0;
        $merRef         = 205.0;
        $rationCible    = $rationCibleRef * ($mer / $merRef);

        $meIdeal = $mer * 100.0 / $rationCible;
        $ecart   = abs($me - $meIdeal) / $meIdeal;

        $se = (int) round(30.0 * max(0.0, 1.0 - $ecart));

        return max(0, min(30, $se));
    }

    /**
     * SST (0–20) : adéquation du stade de vie.
     *
     * @return array{int, string|null}
     */
    private function scoreStade(ProfilAliment $aliment, ProfilChat $chat): array
    {
        $stadeChat    = $chat->stade ?? Stade::ADULTE;
        $stadeAliment = $aliment->stadeVie;

        // Exact ou TOUS
        if ($stadeAliment === Stade::TOUS || $stadeAliment === $stadeChat) {
            return [20, null];
        }

        // Proche : ADULTE ↔ SENIOR
        if (
            ($stadeChat === Stade::ADULTE && $stadeAliment === Stade::SENIOR)
            || ($stadeChat === Stade::SENIOR && $stadeAliment === Stade::ADULTE)
        ) {
            return [10, null];
        }

        // Incompatible
        return [0, 'Stade de vie incompatible'];
    }

    private function contientAllergene(ProfilAliment $aliment, ProfilChat $chat): bool
    {
        if (empty($chat->allergenes)) {
            return false;
        }

        $ingredientsLower = array_map('strtolower', $aliment->ingredients);

        foreach ($chat->allergenes as $allergene) {
            $allergeneLower = strtolower($allergene);
            foreach ($ingredientsLower as $ingredient) {
                if (str_contains($ingredient, $allergeneLower)) {
                    return true;
                }
            }
        }

        return false;
    }
}
