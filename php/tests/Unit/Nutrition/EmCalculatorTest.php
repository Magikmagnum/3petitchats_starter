<?php

declare(strict_types=1);

namespace App\Tests\Unit\Nutrition;

use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\TypeAliment;
use App\Service\Nutrition\EmCalculator;
use PHPUnit\Framework\TestCase;

class EmCalculatorTest extends TestCase
{
    private EmCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new EmCalculator();
    }

    private function aliment(
        float $prot,
        float $lip,
        float $fibres,
        float $cendres,
        float $humidite,
        ?float $energieDeclaree = null,
        TypeAliment $type = TypeAliment::CROQUETTE,
        Stade $stade = Stade::ADULTE
    ): ProfilAliment {
        return new ProfilAliment(
            id: 'test',
            fabricant: 'Test',
            type: $type,
            stadeVie: $stade,
            therapeutique: false,
            proteines: $prot,
            lipides: $lip,
            fibres: $fibres,
            humidite: $humidite,
            cendres: $cendres,
            taurine: 0.12,
            calcium: 1.0,
            phosphore: 0.8,
            sodium: 0.3,
            potassium: 0.8,
            magnesium: 0.06,
            vitamineA: 10000.0,
            vitamineD: 800.0,
            vitamineE: 50.0,
            vitaminesB: ['B1' => 6.0, 'B2' => 5.0, 'B3' => 70.0, 'B6' => 5.0, 'B12' => 0.03],
            energieDeclaree: $energieDeclaree,
            ingredients: [],
            prix: 5.0,
        );
    }

    /** Exemple spec : 32/14/3/8/8 → ME ≈ 353.5 kcal/100g */
    public function testExempleSpec(): void
    {
        $a  = $this->aliment(32, 14, 3, 8, 8);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(353.5, $me, 0.5);
    }

    /** ENA = 100 - 30 - 12 - 3 - 8 - 8 = 39 → ME = 105 + 102 + 136.5 = 343.5 */
    public function testCroquetteStandard(): void
    {
        $a  = $this->aliment(30, 12, 3, 8, 8);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(343.5, $me, 0.5);
    }

    /** ENA = 100 - 34 - 18 - 2 - 7 - 7 = 32 → ME = 119 + 153 + 112 = 384 */
    public function testCroquetteCroissance(): void
    {
        $a  = $this->aliment(34, 18, 2, 7, 7);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(384.0, $me, 1.0);
    }

    /** ENA négatif → exception RG-072 */
    public function testEnaNegatifLanceException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $a = $this->aliment(40, 40, 10, 10, 10); // somme = 110
        $this->calc->calculerAtwater($a);
    }

    /** energieDeclaree plausible (±15%) → priorité fabricant */
    public function testEnergieDeclareePlausible(): void
    {
        // Atwater ≈ 353.5, energieDeclaree = 360 (écart < 15%)
        $a  = $this->aliment(32, 14, 3, 8, 8, 360.0);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(360.0, $me, 0.1);
    }

    /** energieDeclaree non plausible (>15% écart) → Atwater */
    public function testEnergieDeclareNonPlausible(): void
    {
        // Atwater ≈ 353.5, energieDeclaree = 500 (écart >> 15%)
        $a  = $this->aliment(32, 14, 3, 8, 8, 500.0);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(353.5, $me, 1.0);
    }

    /** energieDeclaree null → Atwater */
    public function testEnergieDeclareNulle(): void
    {
        $a  = $this->aliment(32, 14, 3, 8, 8, null);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(353.5, $me, 0.5);
    }

    /** Pâtée humide : 8/5/1/2/75 → ENA = 9 → ME = 28 + 42.5 + 31.5 = 102 */
    public function testPateeHumide(): void
    {
        $a  = $this->aliment(8, 5, 1, 2, 75, null, TypeAliment::PATEE);
        $me = $this->calc->calculer($a);
        $this->assertEqualsWithDelta(102.0, $me, 1.0);
    }
}
