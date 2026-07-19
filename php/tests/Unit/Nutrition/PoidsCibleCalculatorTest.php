<?php

declare(strict_types=1);

namespace App\Tests\Unit\Nutrition;

use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\Enum\Activite;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Objectif;
use App\Service\Nutrition\Enum\Sexe;
use App\Service\Nutrition\Enum\StatutReproducteur;
use App\Service\Nutrition\PoidsCibleCalculator;
use PHPUnit\Framework\TestCase;

class PoidsCibleCalculatorTest extends TestCase
{
    private PoidsCibleCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new PoidsCibleCalculator();
    }

    private function chat(
        float $poidsActuel,
        int $bcs,
        float $refMin = 2.0,
        float $refMax = 6.0,
        Objectif $objectif = Objectif::MAINTIEN
    ): ProfilChat {
        return new ProfilChat(
            race: 'Européen',
            ageMois: 36,
            sexe: Sexe::M,
            poidsActuelKg: $poidsActuel,
            bcs: $bcs,
            statutReproducteur: StatutReproducteur::STERILISE,
            etatPhysio: EtatPhysio::AUCUN,
            nbChatons: 0,
            activite: Activite::MODERE,
            pathologies: [],
            allergenes: [],
            objectif: $objectif,
            alimentActuelId: null,
            stade: null,
            poidsRefMin: $refMin,
            poidsRefMax: $refMax,
        );
    }

    /** RG-050 : BCS 4-5 → poids actuel */
    public function testBcs5RetournePoidActuel(): void
    {
        $resultat = $this->calc->calculer($this->chat(4.5, 5));
        $this->assertEqualsWithDelta(4.5, $resultat, 0.01);
    }

    public function testBcs4RetournePoidActuel(): void
    {
        $resultat = $this->calc->calculer($this->chat(4.0, 4));
        $this->assertEqualsWithDelta(4.0, $resultat, 0.01);
    }

    /** RG-051 : BCS 6 → 6 / 1.10 = 5.45 */
    public function testBcs6Surpoids(): void
    {
        $resultat = $this->calc->calculer($this->chat(6.0, 6));
        // 6 / (1 + 0.10×1) = 6/1.10 ≈ 5.45
        $this->assertEqualsWithDelta(5.45, $resultat, 0.05);
    }

    /** RG-051 : BCS 8 (excès 3) → 6 / 1.30 ≈ 4.62 (spec exemple 2) */
    public function testBcs8EuropeenSpec(): void
    {
        $resultat = $this->calc->calculer($this->chat(6.0, 8));
        $this->assertEqualsWithDelta(4.62, $resultat, 0.05);
    }

    /** RG-051 : BCS 9 (excès 4) → 7 / 1.40 = 5.0 */
    public function testBcs9Obese(): void
    {
        $resultat = $this->calc->calculer($this->chat(7.0, 9));
        $this->assertEqualsWithDelta(5.0, $resultat, 0.05);
    }

    /** RG-052 : BCS 2 (déficit 3) → 3 × 1.30 = 3.9 (spec exemple 3) */
    public function testBcs2Maigreur(): void
    {
        // Siamois : refMin=2.5, refMax=5.0
        $resultat = $this->calc->calculer($this->chat(3.0, 2, 2.5, 5.0));
        $this->assertEqualsWithDelta(3.9, $resultat, 0.05);
    }

    /** RG-052 : BCS 1 (déficit 4) */
    public function testBcs1Maigreur(): void
    {
        $resultat = $this->calc->calculer($this->chat(2.0, 1));
        // 2 × (1 + 0.10×4) = 2 × 1.40 = 2.80, borné à refMin=2.0 et refMax=6.0
        $this->assertEqualsWithDelta(2.8, $resultat, 0.05);
    }

    /** RG-053 : borné par poidsRefMax */
    public function testBornageParRefMax(): void
    {
        // poidsActuel 10 kg BCS 5, refMax = 8 kg (Maine Coon)
        $resultat = $this->calc->calculer($this->chat(10.0, 5, 4.0, 8.0));
        $this->assertEqualsWithDelta(8.0, $resultat, 0.01); // borné au max
    }

    /** RG-053 : borné par poidsRefMin */
    public function testBornageParRefMin(): void
    {
        // BCS 2, poids actuel 1.5 kg, refMin = 2.5 kg (Siamois)
        $resultat = $this->calc->calculer($this->chat(1.5, 2, 2.5, 5.0));
        // 1.5 × 1.30 = 1.95 < 2.5 → borné à 2.5
        $this->assertEqualsWithDelta(2.5, $resultat, 0.01);
    }

    /** Maine Coon BCS 5, 8 kg (spec T26) */
    public function testMaineCoonBcs5(): void
    {
        $resultat = $this->calc->calculer($this->chat(8.0, 5, 4.0, 9.0));
        $this->assertEqualsWithDelta(8.0, $resultat, 0.01);
    }

    /** T08 : obèse BCS 9, 7 kg → cible 4.9 kg */
    public function testT08Obese(): void
    {
        $resultat = $this->calc->calculer($this->chat(7.0, 9, 2.0, 6.0));
        // 7 / (1 + 0.10×4) = 7/1.40 = 5.0, borné à 6.0 → 5.0
        $this->assertEqualsWithDelta(5.0, $resultat, 0.1);
    }
}
