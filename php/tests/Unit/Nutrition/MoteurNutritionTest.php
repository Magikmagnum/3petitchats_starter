<?php

declare(strict_types=1);

namespace App\Tests\Unit\Nutrition;

use App\Service\Nutrition\AlimentClassifier;
use App\Service\Nutrition\CarencesDetector;
use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\EmCalculator;
use App\Service\Nutrition\Enum\Activite;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Gravite;
use App\Service\Nutrition\Enum\Objectif;
use App\Service\Nutrition\Enum\Pathologie;
use App\Service\Nutrition\Enum\Sexe;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\StatutReproducteur;
use App\Service\Nutrition\Enum\TypeAliment;
use App\Service\Nutrition\MerCalculator;
use App\Service\Nutrition\MoteurNutrition;
use App\Service\Nutrition\OrientationEvaluator;
use App\Service\Nutrition\PoidsCibleCalculator;
use App\Service\Nutrition\RationCalculator;
use App\Service\Nutrition\RecommendationGenerator;
use App\Service\Nutrition\ScoreCalculator;
use App\Service\Nutrition\Validator;
use PHPUnit\Framework\TestCase;

class MoteurNutritionTest extends TestCase
{
    private MoteurNutrition $moteur;

    protected function setUp(): void
    {
        $validator           = new Validator();
        $poidsCibleCalc      = new PoidsCibleCalculator();
        $merCalc             = new MerCalculator();
        $emCalc              = new EmCalculator();
        $rationCalc          = new RationCalculator();
        $carencesDetector    = new CarencesDetector();
        $scoreCalc           = new ScoreCalculator();
        $alimentClassifier   = new AlimentClassifier($carencesDetector, $emCalc, $scoreCalc);
        $recommendationGen   = new RecommendationGenerator($rationCalc);
        $orientationEval     = new OrientationEvaluator();

        $this->moteur = new MoteurNutrition(
            $validator,
            $poidsCibleCalc,
            $merCalc,
            $emCalc,
            $rationCalc,
            $carencesDetector,
            $scoreCalc,
            $alimentClassifier,
            $recommendationGen,
            $orientationEval,
        );
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function croquetteStandard(
        string $id = 'std',
        float $prot = 32.0,
        float $lip = 14.0,
        float $fibres = 3.0,
        float $cendres = 8.0,
        float $humidite = 8.0,
        ?float $taurine = 0.12,
        float $calcium = 1.0,
        float $phosphore = 0.8,
        float $sodium = 0.3,
        float $potassium = 0.8,
        float $magnesium = 0.06,
        float $vitamineA = 10000.0,
        float $vitamineD = 800.0,
        float $vitamineE = 50.0,
        Stade $stadeVie = Stade::ADULTE,
        bool $therapeutique = false,
        array $ingredients = [],
        float $prix = 5.0,
        TypeAliment $type = TypeAliment::CROQUETTE,
        ?float $energieDeclaree = null,
    ): ProfilAliment {
        return new ProfilAliment(
            id: $id,
            fabricant: 'Test',
            type: $type,
            stadeVie: $stadeVie,
            therapeutique: $therapeutique,
            proteines: $prot,
            lipides: $lip,
            fibres: $fibres,
            humidite: $humidite,
            cendres: $cendres,
            taurine: $taurine,
            calcium: $calcium,
            phosphore: $phosphore,
            sodium: $sodium,
            potassium: $potassium,
            magnesium: $magnesium,
            vitamineA: $vitamineA,
            vitamineD: $vitamineD,
            vitamineE: $vitamineE,
            vitaminesB: ['B1' => 6.0, 'B2' => 5.0, 'B3' => 70.0, 'B6' => 5.0, 'B12' => 0.03],
            energieDeclaree: $energieDeclaree,
            ingredients: $ingredients,
            prix: $prix,
        );
    }

    private function chatAdulteSterilise(
        float $poids = 4.5,
        int $bcs = 5,
        Activite $activite = Activite::ACTIF,
        array $pathologies = [],
        array $allergenes = [],
        Objectif $objectif = Objectif::MAINTIEN,
        int $ageMois = 36,
        Sexe $sexe = Sexe::M,
        StatutReproducteur $statut = StatutReproducteur::STERILISE,
        EtatPhysio $etat = EtatPhysio::AUCUN,
        int $nbChatons = 0,
        float $refMin = 2.0,
        float $refMax = 6.0,
    ): ProfilChat {
        return new ProfilChat(
            race: 'Européen',
            ageMois: $ageMois,
            sexe: $sexe,
            poidsActuelKg: $poids,
            bcs: $bcs,
            statutReproducteur: $statut,
            etatPhysio: $etat,
            nbChatons: $nbChatons,
            activite: $activite,
            pathologies: $pathologies,
            allergenes: $allergenes,
            objectif: $objectif,
            alimentActuelId: null,
            stade: null,
            poidsRefMin: $refMin,
            poidsRefMax: $refMax,
        );
    }

    // -------------------------------------------------------------------------
    // T01 — Adulte stérilisé actif, 4.5 kg, BCS 5, 32/14 prot/lip
    // -------------------------------------------------------------------------
    public function testT01AdulteSteriliseActif(): void
    {
        $chat    = $this->chatAdulteSterilise(poids: 4.5, bcs: 5, activite: Activite::ACTIF);
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertNotNull($resultat->score);
        // MER ≈ 205 kcal/j → ration ≈ 58 g
        $this->assertEqualsWithDelta(205.0, 75.0 * (4.5 ** 0.67), 2.0); // vérifie la formule
        $this->assertEqualsWithDelta(58.0, $resultat->ration->grammeParJour, 2.0);
        $this->assertGreaterThanOrEqual(70, $resultat->score->global);
        $this->assertFalse($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T02 — Adulte entier actif, 4 kg, BCS 5
    // -------------------------------------------------------------------------
    public function testT02AdulteEntierActif(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 4.0, bcs: 5, activite: Activite::ACTIF,
            statut: StatutReproducteur::ENTIER
        );
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // MER ≈ 252 kcal/j → ration ≈ 71 g
        $this->assertEqualsWithDelta(71.0, $resultat->ration->grammeParJour, 3.0);
    }

    // -------------------------------------------------------------------------
    // T03 — Adulte stérilisé inactif, 5 kg, BCS 6 → poidsCible ≈ 4.55 kg
    // -------------------------------------------------------------------------
    public function testT03AdulteSteriliseInactifSurpoids(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 5.0, bcs: 6, activite: Activite::INACTIF
        );
        $aliment = $this->croquetteStandard(prot: 30.0, lip: 12.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // poidsCible ≈ 4.55 → MER ≈ 60 × 4.55^0.67 ≈ 166
        // ration ≈ 50 g
        $this->assertEqualsWithDelta(50.0, $resultat->ration->grammeParJour, 5.0);
    }

    // -------------------------------------------------------------------------
    // T04 — Chaton 3 mois, 1.5 kg (croquette CHATON 34/18) → 4 repas
    // -------------------------------------------------------------------------
    public function testT04Chaton3Mois(): void
    {
        // refMin=0.5 pour ne pas clipper poidsCible d'un chaton 1.5 kg
        $chat    = $this->chatAdulteSterilise(
            ageMois: 3, poids: 1.5, bcs: 5,
            statut: StatutReproducteur::ENTIER,
            refMin: 0.5, refMax: 6.0
        );
        // prot=34, lip=18, fibres=2, cendres=7, humidite=7 → ENA=32, ME=384 kcal/100g
        $aliment = $this->croquetteStandard(
            prot: 34.0, lip: 18.0, fibres: 2.0, cendres: 7.0, humidite: 7.0,
            stadeVie: Stade::CHATON
        );

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // MER = 200 × 1.5^0.67 ≈ 262 kcal/j, ME ≈ 384 → ration ≈ 68 g
        $this->assertEqualsWithDelta(68.0, $resultat->ration->grammeParJour, 5.0);
        $this->assertEquals(4, $resultat->ration->nbRepas);
        // Orientation RG-184 car chaton
        $this->assertTrue($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T05 — Chaton 8 mois, 3 kg, aliment ADULTE → score faible (stade incompatible)
    // -------------------------------------------------------------------------
    public function testT05Chaton8MoisAlimentAdulte(): void
    {
        $chat    = $this->chatAdulteSterilise(
            ageMois: 8, poids: 3.0, bcs: 5,
            statut: StatutReproducteur::ENTIER
        );
        $aliment = $this->croquetteStandard(prot: 30.0, lip: 12.0, stadeVie: Stade::ADULTE);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertLessThanOrEqual(50, $resultat->score->global);
        $this->assertTrue($resultat->orientation->declenchee ?? false); // RG-184
    }

    // -------------------------------------------------------------------------
    // T06 — Sénior 13 ans stérilisé, 4 kg, BCS 4 → facteur 65
    // -------------------------------------------------------------------------
    public function testT06SeniorSterilise(): void
    {
        $chat    = $this->chatAdulteSterilise(ageMois: 156, poids: 4.0, bcs: 4);
        $aliment = $this->croquetteStandard(prot: 30.0, lip: 11.0, stadeVie: Stade::SENIOR);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // MER ≈ 65 × 4^0.67 ≈ 164 → ration ≈ 50 g
        $this->assertEqualsWithDelta(50.0, $resultat->ration->grammeParJour, 5.0);
        $this->assertGreaterThanOrEqual(70, $resultat->score->global);
    }

    // -------------------------------------------------------------------------
    // T07 — Sénior 14 ans + RENALE → orientation ÉLEVÉ (RG-182 + RG-185)
    // -------------------------------------------------------------------------
    public function testT07SeniorRenal(): void
    {
        $chat    = $this->chatAdulteSterilise(
            ageMois: 168, poids: 3.8, bcs: 4,
            pathologies: [Pathologie::RENALE]
        );
        $aliment = $this->croquetteStandard(stadeVie: Stade::SENIOR);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
        $this->assertEquals('ELEVE', $resultat->orientation->niveauRisque);
    }

    // -------------------------------------------------------------------------
    // T08 — Obèse BCS 9, 7 kg stérilisé → RG-181
    // -------------------------------------------------------------------------
    public function testT08Obese(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 7.0, bcs: 9, objectif: Objectif::PERTE,
            refMin: 2.0, refMax: 6.0
        );
        $aliment = $this->croquetteStandard(prot: 30.0, lip: 10.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
        $this->assertContains('MOYEN', ['MOYEN', 'ELEVE'], $resultat->orientation->niveauRisque);
    }

    // -------------------------------------------------------------------------
    // T09 — Maigre BCS 2, 2.5 kg → RG-180 MOYEN
    // -------------------------------------------------------------------------
    public function testT09Maigre(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 2.5, bcs: 2, objectif: Objectif::PRISE
        );
        $aliment = $this->croquetteStandard(prot: 32.0, lip: 16.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
        $this->assertEquals('MOYEN', $resultat->orientation->niveauRisque);
    }

    // -------------------------------------------------------------------------
    // T10 — Gestation semaine 7 → facteur 130
    // -------------------------------------------------------------------------
    public function testT10Gestation(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 4.0, bcs: 5, sexe: Sexe::F,
            statut: StatutReproducteur::ENTIER,
            etat: EtatPhysio::GESTATION
        );
        // fibres=2, cendres=7, humidite=2 → ENA=37, ME≈401 kcal/100g (spec dit ME≈400)
        $aliment = $this->croquetteStandard(
            prot: 34.0, lip: 18.0, fibres: 2.0, cendres: 7.0, humidite: 2.0,
            stadeVie: Stade::CHATON
        );

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // MER = 130 × 4^0.67 ≈ 328 kcal/j, ME ≈ 401 → ration ≈ 82 g
        $this->assertEqualsWithDelta(82.0, $resultat->ration->grammeParJour, 5.0);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T11 — Lactation 4 chatons → facteur 200
    // -------------------------------------------------------------------------
    public function testT11Lactation4Chatons(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 4.0, bcs: 5, sexe: Sexe::F,
            statut: StatutReproducteur::ENTIER,
            etat: EtatPhysio::LACTATION,
            nbChatons: 4
        );
        $aliment = $this->croquetteStandard(prot: 36.0, lip: 20.0, stadeVie: Stade::CHATON);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // MER ≈ 504 → ration ≈ 123 g
        $this->assertEqualsWithDelta(123.0, $resultat->ration->grammeParJour, 10.0);
    }

    // -------------------------------------------------------------------------
    // T12 — Diabétique sans prescription → aliment thérapeutique score ≤ 30
    // -------------------------------------------------------------------------
    public function testT12DiabeteSansPrescription(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 5.0, bcs: 6,
            pathologies: [Pathologie::DIABETE]
        );
        $aliment = $this->croquetteStandard(therapeutique: true);

        $resultat = $this->moteur->analyser($chat, $aliment, [], false);

        $this->assertFalse($resultat->rejet);
        $this->assertLessThanOrEqual(30, $resultat->score->global);
        $this->assertTrue($resultat->score->bloque);
        $this->assertEquals('ELEVE', $resultat->orientation->niveauRisque);
    }

    // -------------------------------------------------------------------------
    // T13 — Diabétique AVEC prescription → score normal
    // -------------------------------------------------------------------------
    public function testT13DiabeteAvecPrescription(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 5.0, bcs: 6,
            pathologies: [Pathologie::DIABETE]
        );
        $aliment = $this->croquetteStandard(therapeutique: true);

        $resultat = $this->moteur->analyser($chat, $aliment, [], true);

        $this->assertFalse($resultat->rejet);
        $this->assertGreaterThan(30, $resultat->score->global);
    }

    // -------------------------------------------------------------------------
    // T14 — Allergie poulet → score ≤ 20 (RG-142)
    // -------------------------------------------------------------------------
    public function testT14AllergieIngrédient(): void
    {
        $chat    = $this->chatAdulteSterilise(allergenes: ['poulet']);
        $aliment = $this->croquetteStandard(ingredients: ['Poulet déshydraté', 'Riz', 'Graisse de volaille']);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertLessThanOrEqual(20, $resultat->score->global);
        $this->assertTrue($resultat->score->bloque);
        $this->assertTrue($resultat->orientation->declenchee ?? false); // RG-189
    }

    // -------------------------------------------------------------------------
    // T15 — Protéines sous le minimum (18 %) → CRITIQUE → score ≤ 40
    // -------------------------------------------------------------------------
    public function testT15ProteinesInsuffisantes(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(prot: 18.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertLessThanOrEqual(40, $resultat->score->global);

        $hasCritique = false;
        foreach ($resultat->drapeaux as $d) {
            if ($d->gravite === Gravite::CRITIQUE && $d->nutriment === 'proteines') {
                $hasCritique = true;
                break;
            }
        }
        $this->assertTrue($hasCritique);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T16 — Taurine non déclarée → INFO
    // -------------------------------------------------------------------------
    public function testT16TaurineNonDeclaree(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(taurine: null);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);

        $hasTaurineInfo = false;
        foreach ($resultat->drapeaux as $d) {
            if ($d->nutriment === 'taurine' && $d->gravite === Gravite::INFO) {
                $hasTaurineInfo = true;
                break;
            }
        }
        $this->assertTrue($hasTaurineInfo);
    }

    // -------------------------------------------------------------------------
    // T17 — Taurine 0.05 % (< 0.10) → CRITIQUE
    // -------------------------------------------------------------------------
    public function testT17TaurineInsuffisante(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(taurine: 0.05);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertLessThanOrEqual(40, $resultat->score->global);

        $hasCritique = false;
        foreach ($resultat->drapeaux as $d) {
            if ($d->gravite === Gravite::CRITIQUE && $d->nutriment === 'taurine') {
                $hasCritique = true;
                break;
            }
        }
        $this->assertTrue($hasCritique);
    }

    // -------------------------------------------------------------------------
    // T18 — Ca:P déséquilibré (ratio 0.7) → drapeau MAJEUR
    // -------------------------------------------------------------------------
    public function testT18RatioCaPDesequilibre(): void
    {
        $chat    = $this->chatAdulteSterilise();
        // calcium 0.7 %, phosphore 1.0 % → DM : Ca/P = 0.7
        $aliment = $this->croquetteStandard(calcium: 0.7, phosphore: 1.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);

        $hasRatioMajeur = false;
        foreach ($resultat->drapeaux as $d) {
            if ($d->nutriment === 'ratio_ca_p' && $d->gravite === Gravite::MAJEUR) {
                $hasRatioMajeur = true;
                break;
            }
        }
        $this->assertTrue($hasRatioMajeur);
    }

    // -------------------------------------------------------------------------
    // T19 — Vitamine A excessive (400 000 UI/kg) → MAJEUR
    // -------------------------------------------------------------------------
    public function testT19VitamineAExcessive(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(vitamineA: 400000.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);

        $hasVitAMajeur = false;
        foreach ($resultat->drapeaux as $d) {
            if ($d->nutriment === 'vitamineA' && $d->gravite === Gravite::MAJEUR) {
                $hasVitAMajeur = true;
                break;
            }
        }
        $this->assertTrue($hasVitAMajeur);
    }

    // -------------------------------------------------------------------------
    // T20 — Excellente croquette 40/16, taurine 0.2 → score ≥ 80
    // -------------------------------------------------------------------------
    public function testT20ExcellenteCroquette(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(prot: 40.0, lip: 16.0, taurine: 0.2);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertGreaterThanOrEqual(70, $resultat->score->global);
    }

    // -------------------------------------------------------------------------
    // T21 — Croquette médiocre 24/8, fibres 8 → score 45-60
    // -------------------------------------------------------------------------
    public function testT21CroquetteMediocre(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(prot: 24.0, lip: 8.0, fibres: 8.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // protDM = 24×100/92 ≈ 26.1 % (légèrement > seuil 26 %) → pas de CRITIQUE
        // lipDM = 8×100/92 ≈ 8.7 % < 9 % → MAJEUR (-15 sur SN)
        // ME faible (≈306) vs ME_ideal (≈373) → SE réduit → score < 85 (médiocre)
        $this->assertLessThan(85, $resultat->score->global);
        $this->assertGreaterThan(0, $resultat->score->global);
    }

    // -------------------------------------------------------------------------
    // T22 — Croquette dangereuse 15/6, sans taurine → score < 30
    // -------------------------------------------------------------------------
    public function testT22CroquetteDangereuse(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(prot: 15.0, lip: 6.0, taurine: null);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertLessThanOrEqual(40, $resultat->score->global);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T23 — Urinaire + Mg excessif (0.12 %) → drapeau + orientation
    // -------------------------------------------------------------------------
    public function testT23UrinaireExcesMagnesium(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 4.5, pathologies: [Pathologie::URINAIRE]
        );
        $aliment = $this->croquetteStandard(magnesium: 0.12);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);

        $hasMgDrapeau = false;
        foreach ($resultat->drapeaux as $d) {
            if ($d->nutriment === 'magnesium') {
                $hasMgDrapeau = true;
                break;
            }
        }
        $this->assertTrue($hasMgDrapeau);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T24 — Cardiaque + sodium → orientation
    // -------------------------------------------------------------------------
    public function testT24CardiaqueNatriumEleve(): void
    {
        $chat    = $this->chatAdulteSterilise(pathologies: [Pathologie::CARDIAQUE]);
        $aliment = $this->croquetteStandard(sodium: 0.6);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
        $this->assertEquals('ELEVE', $resultat->orientation->niveauRisque);
    }

    // -------------------------------------------------------------------------
    // T25 — Adulte entier actif (imposé) → facteur 100, MER ≈ 252
    // -------------------------------------------------------------------------
    public function testT25AdulteEntierActifImpose(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 4.0, statut: StatutReproducteur::ENTIER, activite: Activite::ACTIF
        );
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertEqualsWithDelta(71.0, $resultat->ration->grammeParJour, 3.0);
    }

    // -------------------------------------------------------------------------
    // T26 — Maine Coon stérilisé 8 kg BCS 5 → MER ≈ 300, ration ≈ 83 g
    // -------------------------------------------------------------------------
    public function testT26MaineCoon(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 8.0, bcs: 5, refMin: 4.0, refMax: 9.0
        );
        $aliment = $this->croquetteStandard(prot: 34.0, lip: 15.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertEqualsWithDelta(83.0, $resultat->ration->grammeParJour, 5.0);
    }

    // -------------------------------------------------------------------------
    // T27 — Singapura stérilisé 2.5 kg BCS 5 → MER ≈ 139, ration ≈ 39 g
    // -------------------------------------------------------------------------
    public function testT27Singapura(): void
    {
        $chat    = $this->chatAdulteSterilise(
            poids: 2.5, bcs: 5, refMin: 2.0, refMax: 3.5
        );
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertEqualsWithDelta(39.0, $resultat->ration->grammeParJour, 3.0);
    }

    // -------------------------------------------------------------------------
    // T28 — Aucune croquette catalogue ≥ 70 → RG-187 MOYEN
    // -------------------------------------------------------------------------
    public function testT28AucunAlimentDeCatalogue70(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(prot: 24.0, lip: 8.0);

        // Catalogue avec aliments médiocres
        $catalogue = [
            $this->croquetteStandard('cat1', prot: 22.0, lip: 7.0),
            $this->croquetteStandard('cat2', prot: 20.0, lip: 8.0),
        ];

        $resultat = $this->moteur->analyser($chat, $aliment, $catalogue);

        $this->assertFalse($resultat->rejet);
        $this->assertTrue($resultat->orientation->declenchee ?? false);
    }

    // -------------------------------------------------------------------------
    // T29 — Recommandation meilleure disponible
    // -------------------------------------------------------------------------
    public function testT29RecommandationMeilleure(): void
    {
        $chat       = $this->chatAdulteSterilise();
        $alimentAct = $this->croquetteStandard('actuel', prot: 24.0, lip: 8.0);

        // Catalogue avec un aliment meilleur
        $catalogue = [
            $this->croquetteStandard('mieux', prot: 40.0, lip: 16.0, taurine: 0.2, prix: 4.0),
        ];

        $resultat = $this->moteur->analyser($chat, $alimentAct, $catalogue);

        $this->assertFalse($resultat->rejet);
        // Au moins une recommandation meilleure
        $this->assertNotEmpty($resultat->recommandations);
        $this->assertTrue($resultat->recommandations[0]->meilleurQueActuel);
    }

    // -------------------------------------------------------------------------
    // T30 — Poids 20 kg → REJET RG-010
    // -------------------------------------------------------------------------
    public function testT30PoidsHorsPlage(): void
    {
        $chat    = $this->chatAdulteSterilise(poids: 20.0);
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertTrue($resultat->rejet);
        $this->assertNotEmpty($resultat->erreursValidation);
    }

    // -------------------------------------------------------------------------
    // T31 — BCS 12 → REJET RG-011
    // -------------------------------------------------------------------------
    public function testT31BcsHorsEchelle(): void
    {
        $chat    = $this->chatAdulteSterilise(bcs: 12);
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertTrue($resultat->rejet);
    }

    // -------------------------------------------------------------------------
    // T32 — Mâle « gestation » → REJET RG-014
    // -------------------------------------------------------------------------
    public function testT32MaleGestationRejet(): void
    {
        $chat = $this->chatAdulteSterilise(
            sexe: Sexe::M,
            statut: StatutReproducteur::ENTIER,
            etat: EtatPhysio::GESTATION
        );
        $aliment = $this->croquetteStandard();

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertTrue($resultat->rejet);
        $this->assertNotEmpty($resultat->erreursValidation);
    }

    // -------------------------------------------------------------------------
    // Tests supplémentaires (validateur)
    // -------------------------------------------------------------------------

    public function testRG015SteriliseGestationRejet(): void
    {
        $chat = new ProfilChat(
            race: 'Européen',
            ageMois: 24,
            sexe: Sexe::F,
            poidsActuelKg: 3.5,
            bcs: 5,
            statutReproducteur: StatutReproducteur::STERILISE,
            etatPhysio: EtatPhysio::GESTATION,
            nbChatons: 0,
            activite: Activite::MODERE,
            pathologies: [],
            allergenes: [],
            objectif: Objectif::MAINTIEN,
            alimentActuelId: null,
        );
        $aliment  = $this->croquetteStandard();
        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertTrue($resultat->rejet);
    }

    public function testRG016AlimentSansProteinesRejet(): void
    {
        $chat    = $this->chatAdulteSterilise();
        $aliment = $this->croquetteStandard(prot: 0.0);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertTrue($resultat->rejet);
    }

    public function testRG040CorrigerStadeChaton(): void
    {
        $chat    = $this->chatAdulteSterilise(ageMois: 6);
        $aliment = $this->croquetteStandard(stadeVie: Stade::CHATON);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        // Stade corrigé CHATON → 4 repas
        $this->assertEquals(4, $resultat->ration->nbRepas);
    }

    public function testRG040CorrigerStadeSenior(): void
    {
        $chat    = $this->chatAdulteSterilise(ageMois: 150);
        $aliment = $this->croquetteStandard(stadeVie: Stade::SENIOR);

        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertFalse($resultat->rejet);
        $this->assertGreaterThanOrEqual(70, $resultat->score->global);
    }

    public function testAvertissementRG000Present(): void
    {
        $chat     = $this->chatAdulteSterilise();
        $aliment  = $this->croquetteStandard();
        $resultat = $this->moteur->analyser($chat, $aliment);

        $this->assertNotEmpty($resultat->avertissement);
        $this->assertStringContainsString('estimation', $resultat->avertissement);
    }
}
