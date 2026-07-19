<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\ResultatAnalyse;
use App\Service\Nutrition\Enum\Stade;

/**
 * Orchestrateur principal du moteur nutritionnel félin (RG-000).
 *
 * Pipeline en 12 étapes défini dans SPEC_MOTEUR_NUTRITIONNEL.md.
 *
 * Avertissement produit (RG-000, bloquant à l'affichage) :
 * le moteur produit une estimation d'aide à la décision, jamais une prescription.
 * Le besoin énergétique individuel varie de ±50 % autour de la moyenne de population
 * (NRC 2006, chap. 3). Tout résultat doit être ajusté dans le temps sur la note
 * d'état corporel réelle et ne remplace pas l'avis d'un vétérinaire.
 */
class MoteurNutrition
{
    public const AVERTISSEMENT_RG000 = 'Ce résultat est une estimation d\'aide à la décision, '
        . 'non une prescription. Le besoin énergétique individuel peut varier de ±50 % '
        . '(NRC 2006). Consultez votre vétérinaire.';

    public function __construct(
        private readonly Validator $validator,
        private readonly PoidsCibleCalculator $poidsCibleCalculator,
        private readonly MerCalculator $merCalculator,
        private readonly EmCalculator $emCalculator,
        private readonly RationCalculator $rationCalculator,
        private readonly CarencesDetector $carencesDetector,
        private readonly ScoreCalculator $scoreCalculator,
        private readonly AlimentClassifier $alimentClassifier,
        private readonly RecommendationGenerator $recommendationGenerator,
        private readonly OrientationEvaluator $orientationEvaluator,
    ) {
    }

    /**
     * Analyse complète (pipeline 12 étapes).
     *
     * @param ProfilAliment[] $catalogue
     */
    public function analyser(
        ProfilChat $chat,
        ProfilAliment $alimentActuel,
        array $catalogue = [],
        bool $prescription = false
    ): ResultatAnalyse {
        // [1-2] Validation
        $rapport = $this->validator->validate($chat, $alimentActuel);

        if ($rapport->isRejet()) {
            return new ResultatAnalyse(
                score: null,
                ration: null,
                drapeaux: [],
                recommandations: [],
                orientation: null,
                avertissement: self::AVERTISSEMENT_RG000,
                rejet: true,
                erreursValidation: $rapport->getErreurs(),
            );
        }

        // [2] Correction du stade
        $stade = $this->validator->corrigerStade($chat->ageMois);
        $chat  = $chat->withStade($stade);

        // [3] Poids cible
        $poidsCible = $this->poidsCibleCalculator->calculer($chat);

        // [4] MER
        $mer = $this->merCalculator->calculer($chat, $poidsCible);

        // [5] EM de l'aliment actuel
        $me = $this->emCalculator->calculer($alimentActuel);

        // [6] Ration
        $ration = $this->rationCalculator->calculer($mer, $me, $chat);

        // [7-8] Analyse nutritionnelle + détection carences
        $drapeaux = $this->carencesDetector->detecter($alimentActuel, $stade, $chat->pathologies);

        // [9] Score
        $score = $this->scoreCalculator->calculer($alimentActuel, $drapeaux, $chat, $mer, $me, $prescription);

        // [10] Classement du catalogue
        $classés = $this->alimentClassifier->classer($catalogue, $chat, $mer, $prescription);

        // [11] Recommandations
        $recommandations = $this->recommendationGenerator->generer(
            $classés,
            $score,
            $alimentActuel,
            $mer,
            $chat,
            $drapeaux
        );

        // [12] Orientation vétérinaire
        $orientation = $this->orientationEvaluator->evaluer($chat, $drapeaux, $ration, $classés);

        return new ResultatAnalyse(
            score: $score,
            ration: $ration,
            drapeaux: $drapeaux,
            recommandations: $recommandations,
            orientation: $orientation,
            avertissement: self::AVERTISSEMENT_RG000,
            rejet: false,
            erreursValidation: $rapport->getErreurs(),
        );
    }
}
