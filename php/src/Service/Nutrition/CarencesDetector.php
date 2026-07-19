<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\Drapeau;
use App\Service\Nutrition\DTO\ProfilAliment;
use App\Service\Nutrition\Enum\Gravite;
use App\Service\Nutrition\Enum\Pathologie;
use App\Service\Nutrition\Enum\Stade;
use App\Service\Nutrition\Enum\TypeAliment;

class CarencesDetector
{
    /**
     * Détecte les carences et excès nutritionnels (RG-090 → RG-129).
     *
     * Toutes les comparaisons se font en matière sèche (DM) : RG-090
     * valeurDM = valeurAsFed × 100 / (100 − humidite)
     *
     * @param Pathologie[] $pathologies
     * @return Drapeau[]
     */
    public function detecter(ProfilAliment $aliment, Stade $stade, array $pathologies = []): array
    {
        $drapeaux = [];
        $h = $aliment->humidite;

        $dm = static function (?float $v) use ($h): ?float {
            if ($v === null) {
                return null;
            }
            if ($h >= 100.0) {
                return null; // éviter division par zéro
            }
            return $v * 100.0 / (100.0 - $h);
        };

        // --- Protéines brutes (min 26 % DM) ---
        $protDM = $dm($aliment->proteines);
        if ($protDM !== null && $protDM < 26.0) {
            $drapeaux[] = new Drapeau(
                'proteines', $protDM, 26.0, null,
                Gravite::CRITIQUE,
                sprintf('Protéines insuffisantes : %.1f %% DM (min 26 %%)', $protDM),
                'Choisir un aliment avec ≥ 26 % de protéines (DM)',
                true
            );
        }

        // --- Lipides (min 9 % DM) ---
        $lipDM = $dm($aliment->lipides);
        if ($lipDM !== null && $lipDM < 9.0) {
            $drapeaux[] = new Drapeau(
                'lipides', $lipDM, 9.0, null,
                Gravite::MAJEUR,
                sprintf('Lipides insuffisants : %.1f %% DM (min 9 %%)', $lipDM),
                'Préférer un aliment avec une teneur lipidique ≥ 9 % DM',
                false
            );
        }

        // --- Taurine ---
        $taurinMin = ($aliment->type === TypeAliment::PATEE) ? 0.20 : 0.10;
        if ($aliment->taurine === null) {
            // RG-092 / RG-020 : manquante → INFO + orienter
            $drapeaux[] = new Drapeau(
                'taurine', null, $taurinMin, null,
                Gravite::INFO,
                'Taurine non déclarée – non vérifiable',
                'Contacter le fabricant pour confirmer la teneur en taurine',
                true
            );
        } else {
            $tauDM = $dm($aliment->taurine);
            if ($tauDM !== null && $tauDM < $taurinMin) {
                $drapeaux[] = new Drapeau(
                    'taurine', $tauDM, $taurinMin, null,
                    Gravite::CRITIQUE,
                    sprintf(
                        'Taurine insuffisante : %.3f %% DM (min %.2f %%)',
                        $tauDM,
                        $taurinMin
                    ),
                    'Choisir un aliment avec une teneur suffisante en taurine',
                    true
                );
            }
        }

        // --- Calcium (0.6 % min, 2.5 % max DM) ---
        $caDM = $dm($aliment->calcium);
        if ($caDM !== null) {
            if ($caDM < 0.6) {
                $orienter = true;
                $drapeaux[] = new Drapeau(
                    'calcium', $caDM, 0.6, 2.5,
                    Gravite::MAJEUR,
                    sprintf('Calcium insuffisant : %.2f %% DM (min 0.6 %%)', $caDM),
                    'Aliment à teneur calcique trop faible',
                    $orienter
                );
            } elseif ($caDM > 2.5) {
                $drapeaux[] = new Drapeau(
                    'calcium', $caDM, 0.6, 2.5,
                    Gravite::MAJEUR,
                    sprintf('Calcium excessif : %.2f %% DM (max 2.5 %%)', $caDM),
                    'Excès calcique à risque osseux',
                    true
                );
            }
        }

        // --- Phosphore (0.5 % min, 1.6 % max DM) ---
        $pDM = $dm($aliment->phosphore);
        if ($pDM !== null) {
            $orienterP = in_array(Pathologie::RENALE, $pathologies, true);
            if ($pDM < 0.5) {
                $drapeaux[] = new Drapeau(
                    'phosphore', $pDM, 0.5, 1.6,
                    Gravite::MAJEUR,
                    sprintf('Phosphore insuffisant : %.2f %% DM (min 0.5 %%)', $pDM),
                    'Teneur en phosphore trop faible',
                    $orienterP
                );
            } elseif ($pDM > 1.6) {
                $drapeaux[] = new Drapeau(
                    'phosphore', $pDM, 0.5, 1.6,
                    Gravite::MAJEUR,
                    sprintf('Phosphore excessif : %.2f %% DM (max 1.6 %%)', $pDM),
                    'Excès phosphorique (risque rénal)',
                    $orienterP
                );
            }
        }

        // --- Ratio Ca:P [1.0, 2.0] ---
        if ($caDM !== null && $pDM !== null && $pDM > 0.0) {
            $ratioCaP = $caDM / $pDM;
            if ($ratioCaP < 1.0 || $ratioCaP > 2.0) {
                $drapeaux[] = new Drapeau(
                    'ratio_ca_p', $ratioCaP, 1.0, 2.0,
                    Gravite::MAJEUR,
                    sprintf('Ratio Ca:P déséquilibré : %.2f (plage 1.0–2.0)', $ratioCaP),
                    'Rééquilibrer le rapport calcium/phosphore',
                    false
                );
            }
        }

        // --- Sodium (0.2 % min DM) ---
        $naDM = $dm($aliment->sodium);
        if ($naDM !== null && $naDM < 0.2) {
            $orienterNa = in_array(Pathologie::CARDIAQUE, $pathologies, true);
            $drapeaux[] = new Drapeau(
                'sodium', $naDM, 0.2, null,
                Gravite::MINEUR,
                sprintf('Sodium insuffisant : %.2f %% DM (min 0.2 %%)', $naDM),
                'Vérifier l\'équilibre électrolytique',
                $orienterNa
            );
        }

        // --- Potassium (0.6 % min DM) ---
        $kDM = $dm($aliment->potassium);
        if ($kDM !== null && $kDM < 0.6) {
            $drapeaux[] = new Drapeau(
                'potassium', $kDM, 0.6, null,
                Gravite::MAJEUR,
                sprintf('Potassium insuffisant : %.2f %% DM (min 0.6 %%)', $kDM),
                'Risque d\'hypokaliémie',
                true
            );
        }

        // --- Magnésium (0.04 % min, 0.10 % max indicatif DM) ---
        $mgDM = $dm($aliment->magnesium);
        if ($mgDM !== null) {
            $orienterMg = in_array(Pathologie::URINAIRE, $pathologies, true);
            if ($mgDM < 0.04) {
                $drapeaux[] = new Drapeau(
                    'magnesium', $mgDM, 0.04, 0.10,
                    Gravite::MINEUR,
                    sprintf('Magnésium insuffisant : %.3f %% DM (min 0.04 %%)', $mgDM),
                    'Teneur en magnésium trop faible',
                    false
                );
            } elseif ($mgDM > 0.10) {
                $drapeaux[] = new Drapeau(
                    'magnesium', $mgDM, 0.04, 0.10,
                    Gravite::MINEUR,
                    sprintf('Magnésium excessif : %.3f %% DM (max 0.10 %% indicatif)', $mgDM),
                    'Excès de magnésium (risque struvite)',
                    $orienterMg
                );
            }
        }

        // --- Vitamine A (3 332 UI/kg min, 333 300 UI/kg max) ---
        // vitamineA est en UI/kg as-fed ; conversion DM idem
        $vitADM = $dm($aliment->vitamineA);
        if ($vitADM !== null) {
            if ($vitADM < 3332.0) {
                $drapeaux[] = new Drapeau(
                    'vitamineA', $vitADM, 3332.0, 333300.0,
                    Gravite::MAJEUR,
                    sprintf('Vitamine A insuffisante : %.0f UI/kg DM (min 3332)', $vitADM),
                    'Risque de déficit en vitamine A',
                    true
                );
            } elseif ($vitADM > 333300.0) {
                $drapeaux[] = new Drapeau(
                    'vitamineA', $vitADM, 3332.0, 333300.0,
                    Gravite::MAJEUR,
                    sprintf('Vitamine A excessive : %.0f UI/kg DM (max 333 300)', $vitADM),
                    'Toxicité vitamine A possible',
                    true
                );
            }
        }

        // --- Vitamine D (280 UI/kg min, 30 080 UI/kg max) ---
        $vitDDM = $dm($aliment->vitamineD);
        if ($vitDDM !== null) {
            if ($vitDDM < 280.0) {
                $drapeaux[] = new Drapeau(
                    'vitamineD', $vitDDM, 280.0, 30080.0,
                    Gravite::MAJEUR,
                    sprintf('Vitamine D insuffisante : %.0f UI/kg DM (min 280)', $vitDDM),
                    'Risque de déficit en vitamine D',
                    true
                );
            } elseif ($vitDDM > 30080.0) {
                $drapeaux[] = new Drapeau(
                    'vitamineD', $vitDDM, 280.0, 30080.0,
                    Gravite::MAJEUR,
                    sprintf('Vitamine D excessive : %.0f UI/kg DM (max 30 080)', $vitDDM),
                    'Toxicité vitamine D possible',
                    true
                );
            }
        }

        // --- Vitamine E (40 UI/kg min DM) ---
        $vitEDM = $dm($aliment->vitamineE);
        if ($vitEDM !== null && $vitEDM < 40.0) {
            $drapeaux[] = new Drapeau(
                'vitamineE', $vitEDM, 40.0, null,
                Gravite::MINEUR,
                sprintf('Vitamine E insuffisante : %.0f UI/kg DM (min 40)', $vitEDM),
                'Déficit en antioxydant',
                false
            );
        }

        // --- Vitamines B ---
        $bSeuils = [
            'B1'  => ['min' => 5.6,  'gravite' => Gravite::MAJEUR,  'orienter' => true,  'nom' => 'Thiamine (B1)'],
            'B2'  => ['min' => 4.0,  'gravite' => Gravite::MINEUR,  'orienter' => false, 'nom' => 'Riboflavine (B2)'],
            'B3'  => ['min' => 60.0, 'gravite' => Gravite::MAJEUR,  'orienter' => false, 'nom' => 'Niacine (B3)'],
            'B6'  => ['min' => 4.0,  'gravite' => Gravite::MINEUR,  'orienter' => false, 'nom' => 'Pyridoxine (B6)'],
            'B12' => ['min' => 0.02, 'gravite' => Gravite::MINEUR,  'orienter' => false, 'nom' => 'Cobalamine (B12)'],
        ];

        foreach ($bSeuils as $cle => $seuil) {
            if (!array_key_exists($cle, $aliment->vitaminesB)) {
                continue; // non déclarée → pas de drapeau (RG-092 INFO réservé aux critiques)
            }
            $valAsFed = $aliment->vitaminesB[$cle];
            // vitaminesB sont en mg/kg ; la conversion DM s'applique de la même façon
            $valDM = ($h < 100.0) ? ($valAsFed * 100.0 / (100.0 - $h)) : null;
            if ($valDM !== null && $valDM < $seuil['min']) {
                $drapeaux[] = new Drapeau(
                    'vitamine' . $cle, $valDM, $seuil['min'], null,
                    $seuil['gravite'],
                    sprintf(
                        '%s insuffisant(e) : %.3f mg/kg DM (min %.2f)',
                        $seuil['nom'],
                        $valDM,
                        $seuil['min']
                    ),
                    'Vérifier la teneur en ' . $seuil['nom'],
                    $seuil['orienter']
                );
            }
        }

        return $drapeaux;
    }
}
