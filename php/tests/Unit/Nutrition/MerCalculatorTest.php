<?php

declare(strict_types=1);

namespace App\Tests\Unit\Nutrition;

use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\Enum\Activite;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Objectif;
use App\Service\Nutrition\Enum\Pathologie;
use App\Service\Nutrition\Enum\Sexe;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\StatutReproducteur;
use App\Service\Nutrition\MerCalculator;
use PHPUnit\Framework\TestCase;

class MerCalculatorTest extends TestCase
{
    private MerCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new MerCalculator();
    }

    private function chat(
        int $ageMois = 36,
        Sexe $sexe = Sexe::M,
        float $poids = 4.5,
        StatutReproducteur $statut = StatutReproducteur::STERILISE,
        EtatPhysio $etat = EtatPhysio::AUCUN,
        int $nbChatons = 0,
        Activite $activite = Activite::MODERE,
        Objectif $objectif = Objectif::MAINTIEN,
        int $bcs = 5,
        Stade $stade = Stade::ADULTE,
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
            pathologies: [],
            allergenes: [],
            objectif: $objectif,
            alimentActuelId: null,
            stade: $stade,
        );
    }

    /** T01 : 75 × 4.5^0.67 ≈ 205 kcal/j */
    public function testAdulteSteriliseActif45kg(): void
    {
        $chat = $this->chat(poids: 4.5, statut: StatutReproducteur::STERILISE, activite: Activite::ACTIF);
        $mer  = $this->calc->calculer($chat, 4.5);
        $this->assertEqualsWithDelta(205.0, $mer, 1.0);
    }

    /** T02 : 100 × 4^0.67 ≈ 252 kcal/j */
    public function testAdulteEntierActif4kg(): void
    {
        $chat = $this->chat(poids: 4.0, statut: StatutReproducteur::ENTIER, activite: Activite::ACTIF);
        $mer  = $this->calc->calculer($chat, 4.0);
        $this->assertEqualsWithDelta(252.0, $mer, 2.0);
    }

    /** Adulte stérilisé inactif : facteur 60 */
    public function testAdulteSteriliseInactif(): void
    {
        $chat = $this->chat(activite: Activite::INACTIF, statut: StatutReproducteur::STERILISE);
        $mer  = $this->calc->calculer($chat, 4.5);
        // 60 × 4.5^0.67 ≈ 164
        $this->assertEqualsWithDelta(164.0, $mer, 2.0);
    }

    /** T04 : Chaton 3 mois, 1.5 kg → 200 × 1.5^0.67 ≈ 262 */
    public function testChatonMoins4Mois(): void
    {
        $chat = $this->chat(ageMois: 3, stade: Stade::CHATON, poids: 1.5);
        $mer  = $this->calc->calculer($chat, 1.5);
        $this->assertEqualsWithDelta(262.0, $mer, 3.0);
    }

    /** Chaton 5 mois : facteur 150 */
    public function testChaton5Mois(): void
    {
        $chat = $this->chat(ageMois: 5, stade: Stade::CHATON, poids: 2.0);
        $mer  = $this->calc->calculer($chat, 2.0);
        // 150 × 2^0.67 ≈ 238
        $this->assertEqualsWithDelta(238.0, $mer, 3.0);
    }

    /** T05 : Chaton 8 mois : facteur 130 */
    public function testChaton8Mois(): void
    {
        $chat = $this->chat(ageMois: 8, stade: Stade::CHATON, poids: 3.0);
        $mer  = $this->calc->calculer($chat, 3.0);
        // 130 × 3^0.67 ≈ 271
        $this->assertEqualsWithDelta(271.0, $mer, 3.0);
    }

    /** T06 : Sénior stérilisé : 65 × 4^0.67 ≈ 164 */
    public function testSeniorSterilise(): void
    {
        $chat = $this->chat(ageMois: 156, statut: StatutReproducteur::STERILISE, stade: Stade::SENIOR, poids: 4.0);
        $mer  = $this->calc->calculer($chat, 4.0);
        $this->assertEqualsWithDelta(164.0, $mer, 2.0);
    }

    /** Sénior entier : 80 × 4^0.67 ≈ 201 */
    public function testSeniorEntier(): void
    {
        $chat = $this->chat(
            ageMois: 156,
            statut: StatutReproducteur::ENTIER,
            stade: Stade::SENIOR,
            poids: 4.0
        );
        $mer = $this->calc->calculer($chat, 4.0);
        $this->assertEqualsWithDelta(201.0, $mer, 2.0);
    }

    /** T10 : Gestation → facteur 130 */
    public function testGestation(): void
    {
        $chat = $this->chat(
            sexe: Sexe::F,
            etat: EtatPhysio::GESTATION,
            statut: StatutReproducteur::ENTIER,
            poids: 4.0,
            stade: Stade::ADULTE
        );
        $mer = $this->calc->calculer($chat, 4.0);
        // 130 × 4^0.67 ≈ 328
        $this->assertEqualsWithDelta(328.0, $mer, 3.0);
    }

    /** T11 : Lactation 4 chatons → 100×(1+0.25×4) × 4^0.67 ≈ 504 */
    public function testLactation4Chatons(): void
    {
        $chat = $this->chat(
            sexe: Sexe::F,
            etat: EtatPhysio::LACTATION,
            nbChatons: 4,
            statut: StatutReproducteur::ENTIER,
            poids: 4.0,
            stade: Stade::ADULTE
        );
        $mer = $this->calc->calculer($chat, 4.0);
        // 100 × 2.0 × 4^0.67 ≈ 504
        $this->assertEqualsWithDelta(504.0, $mer, 5.0);
    }

    /** T08 : Obèse BCS ≥ 7, objectif PERTE → facteur 60 */
    public function testObese(): void
    {
        $chat = $this->chat(
            bcs: 9,
            objectif: Objectif::PERTE,
            statut: StatutReproducteur::STERILISE,
            stade: Stade::ADULTE
        );
        $mer = $this->calc->calculer($chat, 4.9);
        // 60 × 4.9^0.67 ≈ 174
        $this->assertEqualsWithDelta(174.0, $mer, 3.0);
    }

    /** T09 : Maigreur BCS ≤ 3, objectif PRISE → facteur 100 */
    public function testMaigre(): void
    {
        $chat = $this->chat(
            bcs: 2,
            objectif: Objectif::PRISE,
            statut: StatutReproducteur::ENTIER,
            stade: Stade::ADULTE
        );
        $mer = $this->calc->calculer($chat, 3.25);
        // 100 × 3.25^0.67 ≈ 220
        $this->assertEqualsWithDelta(220.0, $mer, 3.0);
    }

    /** T26 : Maine Coon stérilisé 8 kg → 75 × 8^0.67 ≈ 300 */
    public function testMaineCoon8kg(): void
    {
        $chat = $this->chat(
            poids: 8.0,
            statut: StatutReproducteur::STERILISE,
            stade: Stade::ADULTE
        );
        $mer = $this->calc->calculer($chat, 8.0);
        $this->assertEqualsWithDelta(300.0, $mer, 3.0);
    }

    /** T27 : Singapura stérilisé 2.5 kg → 75 × 2.5^0.67 ≈ 139 */
    public function testSingapura25kg(): void
    {
        $chat = $this->chat(
            poids: 2.5,
            statut: StatutReproducteur::STERILISE,
            stade: Stade::ADULTE
        );
        $mer = $this->calc->calculer($chat, 2.5);
        $this->assertEqualsWithDelta(139.0, $mer, 2.0);
    }
}
