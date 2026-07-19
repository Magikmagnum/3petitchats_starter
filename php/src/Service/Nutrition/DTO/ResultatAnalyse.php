<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

class ResultatAnalyse
{
    /**
     * @param Drapeau[]        $drapeaux
     * @param Recommandation[] $recommandations
     * @param string[]         $erreursValidation
     */
    public function __construct(
        public readonly ?Score $score,
        public readonly ?Ration $ration,
        public readonly array $drapeaux,
        public readonly array $recommandations,
        public readonly ?Orientation $orientation,
        public readonly string $avertissement,
        public readonly bool $rejet,
        public readonly array $erreursValidation,
    ) {
    }
}
