<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\Drapeau;
use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\Score;
use App\Service\Nutrition\Enum\Gravite;
use App\Service\Nutrition\Enum\Stade;

class AlimentClassifier
{
    public function __construct(
        private readonly CarencesDetector $carencesDetector,
        private readonly EmCalculator $emCalculator,
        private readonly ScoreCalculator $scoreCalculator,
    ) {
    }

    /**
     * Filtre et trie le catalogue pour un chat donné (RG-150 → RG-164).
     *
     * @param ProfilAliment[] $catalogue
     * @return array<array{aliment: ProfilAliment, score: Score, me: float, drapeaux: Drapeau[]}>
     */
    public function classer(
        array $catalogue,
        ProfilChat $chat,
        float $mer,
        bool $prescription = false
    ): array {
        $candidats = [];

        foreach ($catalogue as $aliment) {
            // RG-150 → RG-153 : filtrage
            if (!$this->compatibleStade($aliment, $chat)) {
                continue;
            }
            if ($aliment->therapeutique && !$prescription) {
                continue;
            }
            if ($this->contientAllergene($aliment, $chat)) {
                continue;
            }

            $me       = $this->emCalculator->calculer($aliment);
            $drapeaux = $this->carencesDetector->detecter($aliment, $chat->stade ?? Stade::ADULTE, $chat->pathologies);
            $score    = $this->scoreCalculator->calculer($aliment, $drapeaux, $chat, $mer, $me, $prescription);

            $candidats[] = [
                'aliment'  => $aliment,
                'score'    => $score,
                'me'       => $me,
                'drapeaux' => $drapeaux,
            ];
        }

        // RG-160 : tri multi-critères
        usort($candidats, function (array $a, array $b) use ($mer): int {
            // 1. score DESC
            $cmp = $b['score']->global <=> $a['score']->global;
            if ($cmp !== 0) {
                return $cmp;
            }

            // 2. drapeaux critiques ASC
            $cmp = $this->nbDrapeauxCritiques($a['drapeaux']) <=> $this->nbDrapeauxCritiques($b['drapeaux']);
            if ($cmp !== 0) {
                return $cmp;
            }

            // 3. protéines DM DESC (RG-161)
            $protA = $this->proteinesDM($a['aliment']);
            $protB = $this->proteinesDM($b['aliment']);
            $cmp   = $protB <=> $protA;
            if ($cmp !== 0) {
                return $cmp;
            }

            // 4. taurine conforme DESC
            $cmp = $this->taurineConforme($b['aliment'], $b['drapeaux']) <=> $this->taurineConforme($a['aliment'], $a['drapeaux']);
            if ($cmp !== 0) {
                return $cmp;
            }

            // 5. écart énergétique ASC
            $ecartA = abs($a['me'] - $mer);
            $ecartB = abs($b['me'] - $mer);
            $cmp    = $ecartA <=> $ecartB;
            if ($cmp !== 0) {
                return $cmp;
            }

            // 6. prix ASC (RG-162)
            return $a['aliment']->prix <=> $b['aliment']->prix;
        });

        return $candidats;
    }

    /** RG-151 : stade compatible */
    private function compatibleStade(ProfilAliment $aliment, ProfilChat $chat): bool
    {
        $stadeChat = $chat->stade ?? Stade::ADULTE;

        return $aliment->stadeVie === Stade::TOUS || $aliment->stadeVie === $stadeChat;
    }

    /** RG-153 */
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

    /** @param Drapeau[] $drapeaux */
    private function nbDrapeauxCritiques(array $drapeaux): int
    {
        return count(array_filter($drapeaux, fn (Drapeau $d) => $d->gravite === Gravite::CRITIQUE));
    }

    private function proteinesDM(ProfilAliment $aliment): float
    {
        if ($aliment->humidite >= 100.0) {
            return 0.0;
        }
        return $aliment->proteines * 100.0 / (100.0 - $aliment->humidite);
    }

    /** @param Drapeau[] $drapeaux */
    private function taurineConforme(ProfilAliment $aliment, array $drapeaux): int
    {
        foreach ($drapeaux as $d) {
            if ($d->nutriment === 'taurine' && in_array($d->gravite, [Gravite::CRITIQUE, Gravite::INFO], true)) {
                return 0;
            }
        }
        return 1;
    }
}
