<?php

declare(strict_types=1);

namespace App\Service\Nutrition\DTO;

class ValidationReport
{
    /** @var string[] */
    private array $erreurs = [];

    /** @var string[] */
    private array $avertissements = [];

    private bool $rejet = false;

    public function addRejet(string $message): void
    {
        $this->rejet = true;
        $this->erreurs[] = $message;
    }

    public function addAvertissement(string $message): void
    {
        $this->avertissements[] = $message;
    }

    public function isRejet(): bool
    {
        return $this->rejet;
    }

    /** @return string[] */
    public function getErreurs(): array
    {
        return $this->erreurs;
    }

    /** @return string[] */
    public function getAvertissements(): array
    {
        return $this->avertissements;
    }
}
