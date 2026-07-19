# Analyse de `AnalyserCroquette.php`

**Fichier :** `php/src/Controller/Helpers/Analyser/AnalyserCroquette.php`
**Taille :** 2381 lignes
**Date d'analyse :** 2026-06-10

---

## Architecture générale du calcul

```
poidIdeal (4kg fixe) ──► BEE = 130 * 4^0.75 = ~367 kcal/j
                              │
K1 (race) × K2 (âge) × K3 (morphologie) × facteurActivite
                              │
                    BE = BEE × facteur global
                              │
              ──────────────────────────────────
              EB = 5.7*prot + 9.4*lip + 4.1*(ENA+fibre)
              D  = 87.9 - 0.88*(fibre*100)/(100-eau)
              ED = EB * D / 100
              EM = ED - 0.77*prot       ← kcal/100g
              ──────────────────────────────────
                              │
              QJ = BE * 100 / EM        ← g/jour
              score = EM / BE
```

---

## Bugs critiques (résultats faux garantis)

### Bug #1 — `getCommentaire()` : le message "parfait" est du dead code

```php
if ($score_croquette <= 1) {
    $commentaire = "Attention ! Pas assez caloriques...";
} elseif ($score_croquette >= 1) {  // ← TOUJOURS vrai si le 1er est faux
    $commentaire = "Attention ! Trop caloriques...";
} else {
    // ← CE BLOC N'EST JAMAIS ATTEINT
    $commentaire = "Félicitations ! Parfaitement adaptées !";
}
```

**Tout score** est soit `≤ 1` soit `≥ 1`. Le message "Félicitations" ne s'affiche **jamais**.
Chaque croquette reçoit toujours un message d'alerte, peu importe la qualité.

---

### Bug #2 — `analyseQualitatif()` : l'ENA est toujours `false`

```php
// FAUX : compare max avec max au lieu de min avec max
if ($ENA <= self::GLUCIDE_VALUE['max'] && $ENA >= self::GLUCIDE_VALUE['max']) {
//                                 ^^^                               ^^^
//                             'max' = 20                        devrait être 'min' = 0
```

Cette condition vérifie `ENA == 20` exactement. En pratique, `ENA` vaut rarement exactement 20.
Résultat : **`analyse_quantitatif_nutriment['ENA']` est toujours `false`**, ce qui fausse le score de chaque croquette.

---

### Bug #3 — K3 : la morphologie "Mince" réduit la ration (logique inversée)

```php
if ($morphologie == "Surpoids")   $this->K3 = 1;    // ← devrait être < 1
elseif ($morphologie == "Obèse")  $this->K3 = 0.85; // ✓ correct
elseif ($morphologie == "Mince")  $this->K3 = 0.7;  // ← BUG : chat maigre mange MOINS ?!
elseif ($morphologie == "Maigre") $this->K3 = 1.1;  // ✓ correct
else                              $this->K3 = 1.3;  // ← "Normal" = 1.3 ??
```

| Morphologie | Valeur actuelle | Valeur attendue | Effet réel |
|-------------|----------------|-----------------|------------|
| Surpoids | 1.0 | ~0.8 | Pas de restriction calorique |
| Mince | **0.7** | **~1.2** | **Chat maigre sous-alimenté** |
| Normal | **1.3** | **1.0** | **Chat normal sur-alimenté de 30%** |

---

### Bug #4 — `$sterilite` reçu mais totalement ignoré

```php
private function setChatParameter(string $race, string $stade, string $activite,
                                   string $morphologie, bool $sterilite) // ← reçu
{
    // $sterilite n'est JAMAIS utilisé dans les calculs
    // Un chat stérilisé devrait avoir un coefficient ~0.8 (besoins réduits de 20%)
}
```

La stérilisation est le facteur le plus impactant sur les besoins caloriques du chat
(réduction de 20–30% selon les vétérinaires). Elle est collectée dans le formulaire,
passée au constructeur, puis **complètement ignorée**.

---

### Bug #5 — `poidIdeal = 4 kg` hardcodé pour toutes les races

```php
private $poidIdeal = 4; // en killogram ← JAMAIS modifié
```

Malgré un `$weightList` complet de 80+ races avec leurs poids (présent dans le même fichier !),
la formule `BEE = 130 * poidIdeal^0.75` utilise toujours **4 kg**, quelle que soit la race saisie.

| Race | Poids réel adulte | Poids utilisé | Erreur BEE |
|------|------------------|---------------|------------|
| Singapura | 2–3 kg | 4 kg | +30 à +65% |
| Maine Coon | 6–9 kg | 4 kg | -30 à -55% |
| Européen | 3–6 kg | 4 kg | correct par hasard |

---

## Problèmes secondaires

### K2 défini deux fois (copier-coller)

```php
// Bloc 1 (lignes ~380-390)
if ($stade == "De 2 à 4 mois") { $this->K2 = 2; }
// ...

// Bloc 2 identique (lignes ~403-413) — écrase silencieusement le premier
if ($stade == "De 2 à 4 mois") { $this->K2 = 2; }
```

Inoffensif car identique, mais révèle un copier-coller non nettoyé.

---

### Les valeurs de `facteurActivite` contredisent la documentation

```php
/* Commentaire dans le code :
 * Chat peu actif : x 1,2
 * Chat modérément actif : x 1,4
 * Chat très actif : x 1,6
 */

// Code réel :
if ($activite == "Calme")          $this->facteurActivite = 0.9;
elseif ($activite == "Très Calme") $this->facteurActivite = 0.8;
elseif ($activite == "Agité")      $this->facteurActivite = 1.1;
else                               $this->facteurActivite = 1.0; // "Modéré"
```

Les valeurs documentées (1.2–1.6) sont correctes selon les standards vétérinaires.
Les valeurs implémentées (0.8–1.1) sont en dessous — un chat "Modéré" devrait être ~1.4.
Les besoins sont **sous-estimés de 20 à 40%** pour les chats actifs.

---

### Code mort hors de la classe (global scope)

Les lignes 610–2381 contiennent des arrays `$tableau_chat`, `$data`, `$weightList`
définis **en dehors de la classe**, dans le scope global du fichier.
Ils ne sont jamais utilisés par la classe. C'est ce qui gonfle le fichier à 2381 lignes.

---

## Résumé : ce qui fonctionne vs ce qui est cassé

| Calcul | Statut | Commentaire |
|--------|--------|-------------|
| Formule BEE (`130 * P^0.75`) | ✅ Cohérente | Valeur standard vétérinaire |
| ENA (`100 - somme nutriments`) | ✅ Correct | Formule standard |
| Energie brute (Atwater) | ✅ Correct | Facteurs 5.7 / 9.4 / 4.1 acceptables |
| Digestibilité | ✅ Cohérente | Formule raisonnable |
| Energie métabolisable | ⚠️ Approximation | `0.77*prot` est une simplification |
| Quantité journalière (`BE*100/EM`) | ✅ Logique correcte | Dépend des bugs amont |
| Score (`EM/BE`) | ⚠️ Incomplet | Correct mais commentaire toujours faux (Bug #1) |
| K2 (âge) | ✅ Cohérent | Valeurs physiologiquement justifiées |
| K1 (race) | ✅ Cohérent | Modulation raisonnable |
| K3 (morphologie) | ❌ Inversé | "Mince" réduit les rations (Bug #3) |
| Stérilisation | ❌ Ignorée | Paramètre reçu, jamais utilisé (Bug #4) |
| Poids par race | ❌ Ignoré | Toujours 4 kg (Bug #5) |
| Check ENA qualitatif | ❌ Toujours faux | Typo `max/max` (Bug #2) |
| Message résultat | ❌ Jamais "parfait" | Dead code (Bug #1) |

---

## Conclusion

Les formules de base (BEE, EM, quantité journalière) sont scientifiquement cohérentes.
En revanche, **5 bugs actifs** faussent les résultats :

- Un chat **normal** est sur-alimenté de 30%
- Un chat **maigre** est sous-alimenté
- La **stérilisation** n'a aucun effet sur les calculs
- Le **poids** est identique pour toutes les races (4 kg)
- Le message de résultat est **systématiquement une alerte**, jamais une validation positive

### Priorité de correction

| Priorité | Bug | Impact |
|----------|-----|--------|
| P0 | Bug #2 : typo `max/max` dans ENA | Score toujours faussé |
| P0 | Bug #1 : dead code `getCommentaire` | Message toujours incorrect |
| P1 | Bug #3 : K3 morphologie inversé | Rations fausses pour "Mince" et "Normal" |
| P1 | Bug #4 : stérilisation ignorée | Facteur majeur absent du calcul |
| P1 | Bug #5 : poids hardcodé à 4 kg | BEE faux pour races hors-norme |
| P2 | facteurActivite sous-estimé | Besoins actifs sous-évalués de 20–40% |
| P3 | K2 en double | Dead code, copier-coller à nettoyer |
| P3 | Code mort hors classe | 1700+ lignes inutiles à supprimer |
