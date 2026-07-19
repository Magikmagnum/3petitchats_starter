<?php

declare(strict_types=1);

namespace App\Service\Nutrition;

use App\Service\Nutrition\DTO\Drapeau;
use App\Service\Nutrition\DTO\Orientation;
use App\Service\Nutrition\DTO\ProfilChat;
use App\Service\Nutrition\DTO\Ration;
use App\Service\Nutrition\DTO\Score;
use App\Service\Nutrition\Enum\EtatPhysio;
use App\Service\Nutrition\Enum\Gravite;
use App\Service\Nutrition\Enum\Objectif;
use App\Service\Nutrition\Enum\Pathologie;
use App\Service\Nutrition\Enum\Stade;

class OrientationEvaluator
{
    private const NIVEAU_POIDS = ['FAIBLE' => 0, 'MOYEN' => 1, 'ELEVE' => 2];

    /**
     * Évalue le besoin d'orientation vétérinaire (RG-180 → RG-192).
     *
     * @param Drapeau[] $drapeaux
     * @param array<array{aliment: mixed, score: Score, me: float, drapeaux: Drapeau[]}> $classés
     */
    public function evaluer(
        ProfilChat $chat,
        array $drapeaux,
        Ration $ration,
        array $classés,
        ?Ration $rationActuelle = null
    ): Orientation {
        $motifs  = [];
        $niveaux = [];

        // RG-180 : BCS ≤ 3
        if ($chat->bcs <= 3) {
            $motifs[]  = 'Maigreur possible de cause pathologique (BCS ≤ 3)';
            $niveaux[] = 'MOYEN';
        }

        // RG-181 : BCS ≥ 8
        if ($chat->bcs >= 8) {
            $motifs[]  = 'Obésité : plan de perte de poids encadré nécessaire (BCS ≥ 8)';
            $niveaux[] = 'MOYEN';
        }

        // RG-182 : pathologies graves
        $pathoGraves = [
            Pathologie::RENALE,
            Pathologie::DIABETE,
            Pathologie::URINAIRE,
            Pathologie::CARDIAQUE,
            Pathologie::HYPERTHYROIDIE,
        ];
        foreach ($pathoGraves as $p) {
            if ($chat->hasPathologie($p)) {
                $motifs[]  = sprintf('Pathologie %s : aliment de prescription requis', $p->value);
                $niveaux[] = 'ELEVE';
                break;
            }
        }

        // RG-183 : drapeau CRITIQUE sur l'aliment actuel
        foreach ($drapeaux as $d) {
            if ($d->gravite === Gravite::CRITIQUE) {
                $motifs[]  = sprintf('Carence critique détectée : %s', $d->nutriment);
                $niveaux[] = 'ELEVE';
                break;
            }
        }

        // RG-184 : stade CHATON, GESTATION ou LACTATION
        $stade = $chat->stade ?? Stade::ADULTE;
        if ($stade === Stade::CHATON
            || $chat->etatPhysio === EtatPhysio::GESTATION
            || $chat->etatPhysio === EtatPhysio::LACTATION
        ) {
            $motifs[]  = 'Besoins nutritionnels spécifiques (chaton / gestation / lactation)';
            $niveaux[] = 'MOYEN';
        }

        // RG-185 : sénior avec pathologie
        if ($stade === Stade::SENIOR && count($chat->pathologies) >= 1) {
            $motifs[]  = 'Chat sénior avec pathologie : risque de polypathologie';
            $niveaux[] = 'MOYEN';
        }

        // RG-186 : écart ration recommandée vs actuelle > ±25 %
        if ($rationActuelle !== null && $rationActuelle->grammeParJour > 0.0) {
            $ecart = abs($ration->grammeParJour - $rationActuelle->grammeParJour)
                / $rationActuelle->grammeParJour;
            if ($ecart > 0.25) {
                $motifs[]  = sprintf(
                    'Écart de ration important (%.0f %%) : transition alimentaire encadrée',
                    $ecart * 100
                );
                $niveaux[] = 'FAIBLE';
            }
        }

        // RG-187 : aucun aliment du catalogue n'atteint ≥ 70
        $aucunSuffisant = true;
        foreach ($classés as $item) {
            if ($item['score']->global >= 70) {
                $aucunSuffisant = false;
                break;
            }
        }
        if ($aucunSuffisant && !empty($classés)) {
            $motifs[]  = 'Aucun aliment du catalogue n\'atteint le seuil de qualité (score ≥ 70)';
            $niveaux[] = 'MOYEN';
        }

        // RG-188 : objectif de poids
        if ($chat->objectif === Objectif::PERTE || $chat->objectif === Objectif::PRISE) {
            $motifs[]  = sprintf('Objectif de poids %s : suivi recommandé', $chat->objectif->value);
            $niveaux[] = 'MOYEN';
        }

        // RG-189 : allergie déclarée
        if (!empty($chat->allergenes)) {
            $motifs[]  = 'Allergie déclarée : diagnostic d\'éviction vétérinaire conseillé';
            $niveaux[] = 'MOYEN';
        }

        if (empty($motifs)) {
            return new Orientation(false, 'FAIBLE', '', '', []);
        }

        // RG-190 : niveau = max des règles déclenchées
        $niveauGlobal = 'FAIBLE';
        foreach ($niveaux as $n) {
            if (self::NIVEAU_POIDS[$n] > self::NIVEAU_POIDS[$niveauGlobal]) {
                $niveauGlobal = $n;
            }
        }

        $urgence = match ($niveauGlobal) {
            'ELEVE' => 'Consultation rapide',
            'MOYEN' => 'Consultation conseillée',
            default => 'Information',
        };

        $typePro = $this->choisirTypePro($niveaux, $chat);

        return new Orientation(true, $niveauGlobal, $urgence, $typePro, $motifs);
    }

    /** @param string[] $niveaux */
    private function choisirTypePro(array $niveaux, ProfilChat $chat): string
    {
        if (in_array('ELEVE', $niveaux, true)) {
            return 'Vétérinaire / Nutritionniste diplômé';
        }

        $aucunSuffisant = false; // RG-187 a déjà ajouté MOYEN si nécessaire

        return 'Vétérinaire';
    }
}
