<?php
/**
 * Vérifie que la couverture globale d'un rapport PHPUnit Clover respecte un seuil minimal.
 * Utilisé par le job GitLab CI `php:test` (gate de couverture).
 *
 * Usage : php scripts/check-coverage.php php/coverage/clover.xml 92
 */

$cloverPath = $argv[1] ?? null;
$threshold = isset($argv[2]) ? (float) $argv[2] : 92.0;

if (!$cloverPath || !is_file($cloverPath)) {
    fwrite(STDERR, "Fichier clover introuvable : {$cloverPath}\n");
    exit(1);
}

$xml = simplexml_load_file($cloverPath);
if ($xml === false) {
    fwrite(STDERR, "Impossible de parser le fichier clover.\n");
    exit(1);
}

$metrics = $xml->project->metrics ?? null;
if ($metrics === null) {
    fwrite(STDERR, "Nœud <metrics> introuvable dans le rapport clover.\n");
    exit(1);
}

$statements = (int) $metrics['statements'];
$coveredStatements = (int) $metrics['coveredstatements'];

if ($statements === 0) {
    fwrite(STDERR, "Aucune instruction analysée : rapport de couverture vide.\n");
    exit(1);
}

$percentage = round(($coveredStatements / $statements) * 100, 2);

echo "Couverture globale : {$percentage}% (seuil requis : {$threshold}%)\n";

if ($percentage < $threshold) {
    fwrite(STDERR, "Échec : couverture insuffisante ({$percentage}% < {$threshold}%).\n");
    exit(1);
}

echo "OK : seuil de couverture respecté.\n";
exit(0);
