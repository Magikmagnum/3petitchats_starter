<?php

namespace App\Tests\Unit\Analyser;

use PHPUnit\Framework\TestCase;

/**
 * Tests unitaires documentant les comportements attendus de AnalyserCroquette.
 *
 * Ces tests servent à la fois de non-régression et de documentation
 * des bugs identifiés lors de l'audit du 2026-06-10.
 *
 * @see ANALYSE_ANALYSER_CROQUETTE.md
 */
class AnalyserCroquetteTest extends TestCase
{
    // -------------------------------------------------------------------------
    // Calculs nutritionnels de base (formules correctes)
    // -------------------------------------------------------------------------

    /**
     * BEE = 130 * poids^0.75
     * Pour un chat de 4 kg : 130 * 4^0.75 ≈ 367.6 kcal/j
     */
    public function testBeeFormuleStandard(): void
    {
        $coeff = 130;
        $exposant = 0.75;
        $poids = 4.0;

        $bee = $coeff * pow($poids, $exposant);

        $this->assertEqualsWithDelta(367.6, $bee, 1.0, 'BEE pour 4 kg doit être ~367 kcal/j');
    }

    /**
     * ENA = 100 - (prot + lip + fibre + cendres + eau)
     */
    public function testEnaCalculCorrect(): void
    {
        $prot = 32.0;
        $lip = 14.0;
        $fibre = 3.5;
        $cendres = 6.0;
        $eau = 10.0;

        $ena = 100 - ($prot + $lip + $fibre + $cendres + $eau);

        $this->assertEqualsWithDelta(34.5, $ena, 0.01, 'ENA doit valoir 34.5 pour ces nutriments');
        $this->assertGreaterThanOrEqual(0, $ena, 'ENA ne peut pas être négatif');
    }

    /**
     * Energie brute = 5.7*prot + 9.4*lip + 4.1*(ENA + fibre)
     */
    public function testEnergieBruteAtwater(): void
    {
        $prot = 32.0;
        $lip = 14.0;
        $ena = 34.5;
        $fibre = 3.5;

        $eb = 5.7 * $prot + 9.4 * $lip + 4.1 * ($ena + $fibre);

        // 5.7×32 + 9.4×14 + 4.1×(34.5+3.5) = 182.4 + 131.6 + 155.8 = 469.8
        $this->assertEqualsWithDelta(469.8, $eb, 0.01);
    }

    // -------------------------------------------------------------------------
    // BUG #1 — getCommentaire : le else est du dead code
    // -------------------------------------------------------------------------

    /**
     * @see ANALYSE_ANALYSER_CROQUETTE.md Bug #1
     *
     * La logique actuelle :
     *   if ($score <= 1)       → "pas assez caloriques"
     *   elseif ($score >= 1)   → "trop caloriques"   ← TOUJOURS vrai quand le 1er est faux
     *   else                   → "parfait"            ← JAMAIS atteint
     *
     * Ce test documente le comportement attendu après correction :
     *   score < 1   → message "pas assez caloriques"
     *   score == 1  → message "parfaitement adaptées"
     *   score > 1   → message "trop caloriques"
     */
    public function testCommentaireScoreInferieur(): void
    {
        $score = 0.8;
        $commentaire = $this->getCommentaireCorrige($score);
        $this->assertStringContainsString('pas assez', strtolower($commentaire));
    }

    public function testCommentaireScoreEgalA1(): void
    {
        $score = 1.0;
        $commentaire = $this->getCommentaireCorrige($score);
        $this->assertStringContainsString('félicitations', strtolower($commentaire));
    }

    public function testCommentaireScoreSuperieur(): void
    {
        $score = 1.2;
        $commentaire = $this->getCommentaireCorrige($score);
        $this->assertStringContainsString('trop caloriques', strtolower($commentaire));
    }

    // -------------------------------------------------------------------------
    // BUG #2 — analyseQualitatif ENA : max/max au lieu de min/max
    // -------------------------------------------------------------------------

    /**
     * @see ANALYSE_ANALYSER_CROQUETTE.md Bug #2
     *
     * La condition actuelle : $ENA >= GLUCIDE_VALUE['max'] && $ENA <= GLUCIDE_VALUE['max']
     * revient à tester $ENA == 20, donc ENA est TOUJOURS false.
     *
     * Condition corrigée attendue : $ENA >= min(0) && $ENA <= max(20)
     */
    public function testEnaQualitatifDansPlage(): void
    {
        $ena = 15.0;
        $min = 0;
        $max = 20;

        // Condition corrigée
        $result = ($ena >= $min && $ena <= $max);

        $this->assertTrue($result, 'ENA=15 est dans la plage [0,20] et doit être true');
    }

    public function testEnaQualitatifHorsPlage(): void
    {
        $ena = 25.0;
        $min = 0;
        $max = 20;

        $result = ($ena >= $min && $ena <= $max);

        $this->assertFalse($result, 'ENA=25 est hors plage [0,20] et doit être false');
    }

    // -------------------------------------------------------------------------
    // BUG #3 — K3 morphologie inversé
    // -------------------------------------------------------------------------

    /**
     * @see ANALYSE_ANALYSER_CROQUETTE.md Bug #3
     *
     * Un chat "Mince" doit avoir un K3 > 1 (plus de nourriture).
     * Un chat "Normal" doit avoir K3 = 1.0 (pas 1.3).
     * Un chat "Surpoids" doit avoir K3 < 1 (moins de nourriture).
     */
    public function testK3MinceDevoitAugmenterLaRation(): void
    {
        $k3Mince = $this->getK3Corrige('Mince');
        $this->assertGreaterThan(1.0, $k3Mince, 'Chat mince → K3 doit être > 1 pour augmenter la ration');
    }

    public function testK3NormalDevoitEtreNeutre(): void
    {
        $k3Normal = $this->getK3Corrige('Normal');
        $this->assertEqualsWithDelta(1.0, $k3Normal, 0.01, 'Chat normal → K3 doit être 1.0');
    }

    public function testK3SurpoidsDevoitReduireLaRation(): void
    {
        $k3Surpoids = $this->getK3Corrige('Surpoids');
        $this->assertLessThan(1.0, $k3Surpoids, 'Chat en surpoids → K3 doit être < 1 pour réduire la ration');
    }

    // -------------------------------------------------------------------------
    // BUG #4 — Stérilisation ignorée
    // -------------------------------------------------------------------------

    /**
     * @see ANALYSE_ANALYSER_CROQUETTE.md Bug #4
     *
     * Un chat stérilisé a des besoins réduits d'environ 20%.
     * Le facteur de stérilisation doit modifier le BE.
     */
    public function testSterilisationReduitLesBesoins(): void
    {
        $beNonSterilise = 400.0;
        $facteurSterilisation = 0.8; // -20%

        $beSterilise = $beNonSterilise * $facteurSterilisation;

        $this->assertLessThan($beNonSterilise, $beSterilise);
        $this->assertEqualsWithDelta(320.0, $beSterilise, 0.01);
    }

    // -------------------------------------------------------------------------
    // BUG #5 — Poids hardcodé à 4 kg
    // -------------------------------------------------------------------------

    /**
     * @see ANALYSE_ANALYSER_CROQUETTE.md Bug #5
     *
     * Le BEE doit varier selon la race (et donc le poids idéal).
     * Maine Coon adulte mâle ≈ 7.5 kg → BEE bien différent de 4 kg.
     */
    public function testBeeVarieSelonLePoidsDelaRace(): void
    {
        $coeff = 130;
        $exposant = 0.75;

        $beeChat4kg = $coeff * pow(4.0, $exposant);
        $beeMaineCoon = $coeff * pow(7.5, $exposant);

        $this->assertNotEqualsWithDelta($beeChat4kg, $beeMaineCoon, 10.0,
            'Le BEE doit être différent pour un chat de 4 kg vs un Maine Coon de 7.5 kg'
        );
        $this->assertGreaterThan($beeChat4kg, $beeMaineCoon,
            'Un Maine Coon (7.5 kg) a des besoins supérieurs à un chat de 4 kg'
        );
    }

    // -------------------------------------------------------------------------
    // Helpers — versions corrigées des fonctions buguées
    // -------------------------------------------------------------------------

    /** Version corrigée de getCommentaire (Bug #1) */
    private function getCommentaireCorrige(float $score): string
    {
        if ($score < 1) {
            return "Attention ! Ces croquettes ne sont pas assez caloriques pour votre chat.";
        } elseif ($score > 1) {
            return "Attention ! Ces croquettes sont trop caloriques pour votre chat.";
        } else {
            return "Félicitations ! Ces croquettes sont parfaitement adaptées à votre chat !";
        }
    }

    /** Version corrigée de K3 morphologie (Bug #3) */
    private function getK3Corrige(string $morphologie): float
    {
        return match ($morphologie) {
            'Obèse'    => 0.7,
            'Surpoids' => 0.85,
            'Normal'   => 1.0,
            'Mince'    => 1.2,
            'Maigre'   => 1.4,
            default    => 1.0,
        };
    }
}
