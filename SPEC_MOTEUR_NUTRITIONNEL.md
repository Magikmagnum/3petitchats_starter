# Spécification algorithmique — Moteur d'analyse nutritionnelle féline NicePet

**Statut** : spécification de conception, directement implémentable (PHP 8.1 / Symfony,
transposable Java / Python / C#).
**Public** : développeurs, sans décision métier à inventer.
**Référentiels normatifs** : FEDIAF 2020, NRC 2006, WSAVA *Global Nutrition Guidelines*,
AAHA/AAFP *Feline Life Stage Guidelines 2021*, *Merck Veterinary Manual*, AAFCO *Cat Food
Nutrient Profiles* (édition 2014, révision courante).

**Convention** : chaque règle métier est numérotée `RG-xxx`. Chaque constante est référencée
`C-xxx` et sourcée dans l'annexe A. Toutes les unités sont explicites. Les valeurs qui
dépendent de l'édition exacte d'un référentiel sont signalées « ⚠ à verrouiller sur l'édition
PDF retenue par le dossier ».

> **Avertissement produit (RG-000, bloquant à l'affichage)** : le moteur produit une
> **estimation d'aide à la décision**, jamais une prescription. Le besoin énergétique
> individuel varie de ±50 % autour de la moyenne de population (NRC 2006, chap. 3). Tout
> résultat doit être ajusté dans le temps sur la note d'état corporel réelle et ne remplace
> pas l'avis d'un vétérinaire.

---

## 1. Architecture générale (pipeline)

```
[1] Profil du chat  ──►  [2] Validation  ──►  [3] Poids cible  ──►  [4] MER
                                                                        │
[5] Énergie métabolisable des aliments  ◄───────────────────────────────┘
        │
        ▼
[6] Ration  ──►  [7] Analyse nutritionnelle  ──►  [8] Détection des carences
        │                                                   │
        ▼                                                   ▼
[9] Scores  ──►  [10] Classement des aliments  ──►  [11] Recommandations  ──►  [12] Orientation vétérinaire
```

| # | Étape | Objectif | Entrées | Sorties | Dépendances |
|---|---|---|---|---|---|
| 1 | Profil chat | Recueillir les données de l'animal | Formulaire | `Chat` | — |
| 2 | Validation | Rejeter/corriger les données invalides | `Chat`, `Aliment[]` | `Chat` normalisé, `ValidationReport` | 1 |
| 3 | Poids cible | Déterminer le poids de référence pour le calcul | `Chat` (race, BCS, poids) | `poidsCible` (kg) | 2 |
| 4 | MER | Besoin énergétique d'entretien | `Chat`, `poidsCible` | `MER` (kcal/j) | 3 |
| 5 | EM aliment | Énergie métabolisable de chaque aliment | `Aliment` | `ME` (kcal/100 g) | 2 |
| 6 | Ration | Grammes/jour pour l'aliment évalué | `MER`, `ME` | `ration` (g/j), repas | 4, 5 |
| 7 | Analyse nutritionnelle | Convertir en matière sèche, comparer aux profils | `Aliment`, `Chat.stade` | `AnalyseNutriments` | 5 |
| 8 | Carences | Système expert de conformité par nutriment | `AnalyseNutriments` | `Drapeau[]` | 7 |
| 9 | Scores | Note 0-100 de l'aliment pour ce chat | `MER`,`ME`,`Drapeau[]`,`Chat` | `Score` | 4-8 |
| 10 | Classement | Filtrer/trier le catalogue pour ce chat | `Aliment[]`, `Chat` | `Aliment[]` classés | 9 |
| 11 | Recommandations | Top 3 argumenté | `Aliment[]` classés, aliment actuel | `Recommandation[]` | 10 |
| 12 | Orientation | Moteur de règles de renvoi | `Chat`, `Drapeau[]`, écarts | `Orientation` | 2-11 |

---

## 2. Modèle de données

### 2.1 `Chat`

| Champ | Type | Contrainte | Note |
|---|---|---|---|
| `race` | string (enum `Race`) | ∈ table des races | fournit `poidsReference` (min,max,moyen) |
| `ageMois` | int | 1 ≤ x ≤ 360 | 1 mois à 30 ans |
| `sexe` | enum {M, F} | requis | conditionne gestation/lactation |
| `poidsActuelKg` | float | 0.3 ≤ x ≤ 15.0 | pesée déclarée |
| `bcs` | int | 1 ≤ x ≤ 9 | échelle WSAVA 9 points |
| `statutReproducteur` | enum {ENTIER, STERILISE} | requis | facteur MER |
| `etatPhysio` | enum {AUCUN, GESTATION, LACTATION} | F uniquement | majoration MER |
| `nbChatons` | int | 0 ≤ x ≤ 8 | si LACTATION |
| `activite` | enum {INACTIF, MODERE, ACTIF} | requis | facteur MER |
| `pathologies` | set<enum `Pathologie`> | peut être vide | {RENALE, DIABETE, URINAIRE, OBESITE, ALLERGIE, HYPERTHYROIDIE, CARDIAQUE, DIGESTIVE, AUTRE} |
| `allergenes` | set<string> | peut être vide | ingrédients à exclure |
| `objectif` | enum {MAINTIEN, PERTE, PRISE} | dérivable du BCS | peut être imposé par l'utilisateur |
| `alimentActuelId` | ref `Aliment` \| null | — | croquette à juger |

### 2.2 `Aliment`

Toutes les teneurs analytiques sont exprimées **telles quelles** (« as fed », % du produit),
avec conversion en **matière sèche** (DM) par le moteur (RG-070).

| Champ | Type | Unité | Contrainte |
|---|---|---|---|
| `id` | string | — | clé |
| `fabricant` | string | — | — |
| `type` | enum {CROQUETTE, PATEE, MIXTE} | — | croquette = sec |
| `stadeVie` | enum {CHATON, ADULTE, SENIOR, TOUS} | — | AAFCO/FEDIAF life stage |
| `therapeutique` | bool | — | true = aliment de prescription |
| `proteines` | float | % as fed | ≥ 0 |
| `lipides` | float | % as fed | ≥ 0 |
| `fibres` | float | % as fed | ≥ 0 |
| `humidite` | float | % as fed | 0 ≤ x ≤ 95 |
| `cendres` | float | % as fed | ≥ 0 |
| `taurine` | float | % as fed | ≥ 0 |
| `calcium` | float | % as fed | ≥ 0 |
| `phosphore` | float | % as fed | ≥ 0 |
| `sodium` | float | % as fed | ≥ 0 |
| `potassium` | float | % as fed | ≥ 0 |
| `magnesium` | float | % as fed | ≥ 0 |
| `vitamineA` | float | UI/kg | ≥ 0 |
| `vitamineD` | float | UI/kg | ≥ 0 |
| `vitamineE` | float | UI/kg | ≥ 0 |
| `vitaminesB` | map<string,float> | mg/kg | B1,B2,B3,B6,B12… |
| `energieDeclaree` | float \| null | kcal/100 g | si fournie par le fabricant |
| `ingredients` | list<string> | — | détection allergènes |
| `prix` | float | €/kg | ≥ 0 |

### 2.3 Objets de sortie

- `AnalyseNutriments` : teneurs converties en DM + par 1000 kcal, `ME` (kcal/100 g), stade.
- `Drapeau` : `{nutriment, valeur, seuilMin, seuilMax, gravite∈{INFO,MINEUR,MAJEUR,CRITIQUE}, message, recommandation, orienter:bool}`.
- `Score` : `{global:0..100, energetique, nutritionnel, stade, bloque:bool, raisons[]}`.
- `Recommandation` : `{alimentId, score, rationGJ, gains[], meilleurQueActuel:bool}`.
- `Orientation` : `{declenchee:bool, niveauRisque∈{FAIBLE,MOYEN,ELEVE}, urgence, typePro, motifs[]}`.

---

## 3. Validation des données (RG-010 → RG-029)

| Règle | Condition | Action |
|---|---|---|
| RG-010 | `poidsActuelKg` < 0.3 ou > 15.0 | REJET « poids hors plage physiologique » |
| RG-011 | `bcs` ∉ [1,9] | REJET « BCS hors échelle WSAVA » |
| RG-012 | `ageMois` < 1 ou > 360 | REJET |
| RG-013 | `ageMois` ≥ 12 mais `stadeVie` demandé CHATON | INCOHÉRENCE → recalcul du stade (RG-040) |
| RG-014 | `etatPhysio` ∈ {GESTATION,LACTATION} et `sexe` = M | REJET « incohérence sexe/état » |
| RG-015 | `statutReproducteur` = STERILISE et `etatPhysio` ≠ AUCUN | REJET |
| RG-016 | Aliment : `proteines` = 0 | REJET aliment « aliment sans protéines invalide » |
| RG-017 | Aliment : somme(`proteines+lipides+fibres+humidite+cendres`) > 100 | REJET « analyse > 100 % » |
| RG-018 | Aliment : `humidite` > 20 et `type` = CROQUETTE | AVERTISSEMENT (probable erreur de saisie) |
| RG-019 | Champ nutritionnel requis manquant (protéines, lipides, humidité, cendres) | REJET si absent ; sinon imputation interdite |
| RG-020 | `taurine` manquante | AVERTISSEMENT + drapeau « donnée manquante » (ne pas imputer 0 comme valeur réelle, mais traiter comme non vérifiable → orientation possible) |
| RG-021 | `nbChatons` > 0 et `etatPhysio` ≠ LACTATION | Ignorer `nbChatons` |
| RG-022 | `poidsActuelKg` hors [0.5×`poidsReference.min`, 2×`poidsReference.max`] de la race | AVERTISSEMENT « poids atypique pour la race » |

Règle de correction du stade de vie (RG-040) :

```
SI ageMois < 12          → stade = CHATON
SINON SI ageMois ≥ 132   → stade = SENIOR        // 11 ans (AAHA : mature/senior ≥ 11)
SINON                    → stade = ADULTE
```
> C-001 : seuil sénior 11 ans = 132 mois, d'après AAHA/AAFP 2021 (catégorie *Senior* ≥ 11 ans).

---

## 4. Calcul du poids cible (RG-050 → RG-059)

Objectif : le MER doit se calculer sur le **poids idéal visé**, pas le poids actuel, pour ne
pas entretenir un surpoids (WSAVA weight management).

Données : `poidsActuelKg`, `bcs`, `poidsReference` (race).

Constante C-010 : **chaque point de BCS au-dessus de 5/9 ≈ +10 % de poids corporel**
(WSAVA Body Condition Score chart, échelle 9 points).

```
BCS_IDEAL = 5
excès = bcs - BCS_IDEAL

SI bcs entre 4 et 5 :
    poidsCible = poidsActuelKg                       // déjà idéal (RG-050)
SINON SI bcs ≥ 6 :                                    // surpoids/obésité (RG-051)
    poidsCible = poidsActuelKg / (1 + 0.10 × excès)  // rétro-calcul du poids idéal
SINON SI bcs ≤ 3 :                                    // maigreur (RG-052)
    déficit = BCS_IDEAL - bcs
    poidsCible = poidsActuelKg × (1 + 0.10 × déficit)
    orienter = VRAI                                   // cause médicale possible

// Garde-fou race (RG-053)
poidsCible = borne(poidsCible, poidsReference.min, poidsReference.max)
```

> Exemple 1 — Maine Coon, poids actuel 8 kg, BCS 5 → poidsCible = 8 kg.
> Exemple 2 — Européen, poids actuel 6 kg, BCS 8 (excès 3) → 6 / 1.30 = **4.62 kg**.
> Exemple 3 — Siamois, poids actuel 3 kg, BCS 2 (déficit 3) → 3 × 1.30 = 3.9 kg, borné au max race.

RG-054 : si `objectif` = PERTE ou PRISE est imposé par l'utilisateur, il prime sur le calcul
BCS mais reste borné par `poidsReference`.

---

## 5. Calcul du MER (RG-060 → RG-069)

### 5.1 Équation de base

Modèle **félin** FEDIAF/NRC (et non l'équation générique 0,75) :

```
MER = FACTEUR × (poidsCible)^0.67          [kcal/jour]
```

> C-020 : exposant métabolique **0,67** spécifique au chat (NRC 2006 ; FEDIAF 2020).
> Justification : l'énergie d'entretien féline suit l'allométrie 0,67, distincte de
> l'exposant 0,75 de Kleiber utilisé pour le RER inter-espèces. Utiliser 0,75 surestime
> l'énergie des chats lourds et la sous-estime pour les légers.

### 5.2 Table des facteurs (C-021)

| Catégorie (ordre d'évaluation) | FACTEUR (kcal·kg⁻⁰·⁶⁷·j⁻¹) | Source / justification |
|---|---|---|
| Gestation | 100 → 140 (progressif selon semaine) | FEDIAF (besoin croissant en fin de gestation) |
| Lactation | 100 × (1 + 0.25 × min(nbChatons,6)) | FEDIAF (majoration par chaton allaité) |
| Chaton < 4 mois | 200 | FEDIAF/NRC : ~2× l'entretien adulte |
| Chaton 4–6 mois | 150 | FEDIAF (dégressif) |
| Chaton 7–11 mois | 130 | FEDIAF (dégressif) |
| Obésité (objectif PERTE, BCS ≥ 7) | 60 (sur poidsCible) | AAHA/WSAVA restriction calorique encadrée |
| Maigreur (objectif PRISE, BCS ≤ 3) | 100 (sur poidsCible) + suivi | WSAVA reprise de poids |
| Sénior (≥ 11 ans) stérilisé | 65 | AAHA + FEDIAF inactif |
| Sénior entier | 80 | AAHA |
| Adulte stérilisé, inactif | 52–65 → **60** | FEDIAF « inactif / prédisposé obésité » |
| Adulte stérilisé | **75** | FEDIAF ; cohérent −25 % vs entier (étude post-stérilisation) |
| Adulte entier, actif | **100** | NRC 2006 / FEDIAF « actif » |

RG-060 : évaluer les catégories **de haut en bas**, première correspondance retenue
(gestation/lactation > croissance > objectif thérapeutique > âge > statut/activité).

RG-061 : pour la gestation, FACTEUR interpolé linéairement de 100 (semaine 0) à 140
(semaine 9). À défaut de semaine connue, utiliser 130.

> Exemple — Européen stérilisé, actif, poidsCible 4.5 kg : catégorie « adulte stérilisé »
> (l'activité ACTIF ne relève pas la catégorie au-dessus du statut stérilisé sauf choix
> produit ; RG-062 : un stérilisé ACTIF prend FACTEUR = 75, un stérilisé INACTIF = 60).
> MER = 75 × 4.5^0.67 = 75 × 2.74 = **205 kcal/j**.

---

## 6. Calcul de l'énergie métabolisable de l'aliment (RG-070 → RG-079)

### 6.1 Choix de méthode

Deux méthodes de référence. **Méthode retenue : Atwater modifié (FEDIAF)** pour un service
grand public, car elle ne nécessite pas de coefficients de digestibilité mesurés (souvent
indisponibles sur l'étiquette). L'équation prédictive NRC (avec digestibilité estimée) est
conservée en **fallback** si `energieDeclaree` et digestibilité fiables sont fournies.

RG-070 : priorité de la source d'énergie :
1. `energieDeclaree` du fabricant si présente et plausible (RG-073) ;
2. sinon Atwater modifié (RG-071).

### 6.2 Atwater modifié (C-030)

```
ENA = 100 - proteines - lipides - fibres - cendres - humidite    // extractif non azoté (%)
SI ENA < 0 → REJET (RG-072, analyse incohérente)

ME = (3.5 × proteines) + (8.5 × lipides) + (3.5 × ENA)           // kcal / 100 g
```

> C-030 : facteurs Atwater modifiés chat/chien FEDIAF = protéines 3,5 ; lipides 8,5 ;
> ENA 3,5 kcal/g. Ce sont des valeurs d'**énergie métabolisable**, contrairement aux
> facteurs d'énergie brute (5,7/9,4/4,1) du moteur d'origine, qui surestimaient l'énergie.

RG-073 : contrôle de plausibilité — si `energieDeclaree` s'écarte de plus de ±15 % du calcul
Atwater, retenir Atwater et lever un AVERTISSEMENT.

> Exemple — croquette 32 % prot, 14 % lip, 3 % fibre, 8 % cendre, 8 % humidité :
> ENA = 100−32−14−3−8−8 = 35 %.
> ME = 3.5×32 + 8.5×14 + 3.5×35 = 112 + 119 + 122.5 = **353.5 kcal/100 g**.

---

## 7. Calcul de la ration (RG-080 → RG-089)

```
rationBrute = MER × 100 / ME            // g/jour  (RG-080)
ration = arrondi(rationBrute, 1 g)      // RG-081, arrondi au gramme
```

RG-082 (bornes de cohérence) :
```
rationMin = 0.5 g par (kcal MER / 100)   // garde-fou bas
rationMax = 2.0 × rationBrute            // garde-fou haut
SI ration < 10 g OU ration > 400 g → AVERTISSEMENT « ration atypique, vérifier les saisies »
```

RG-083 (répartition en repas) :
```
SI stade = CHATON        → nbRepas = 3 à 4
SINON SI pathologie DIABETE → nbRepas = 2 (synchronisation insuline, avis vété)
SINON                    → nbRepas = 2
portionParRepas = arrondi(ration / nbRepas, 1 g)
```

> Exemple — MER 205 kcal/j, ME 353,5 kcal/100 g : ration = 205×100/353.5 = **58 g/j**,
> soit 2 repas de 29 g.

---

## 8. Détection des carences — système expert (RG-090 → RG-129)

### 8.1 Principe

RG-090 : toutes les comparaisons se font sur **matière sèche (DM)** :
`valeurDM = valeurAsFed × 100 / (100 − humidite)`.

RG-091 : le profil de référence dépend du stade (CHATON/GESTATION/LACTATION → profil
*Croissance & Reproduction* ; ADULTE/SENIOR → profil *Entretien adulte*).

RG-092 : une teneur **manquante** (ex. taurine non déclarée) ne vaut pas 0 → gravité
`INFO` + `orienter` si nutriment critique (taurine, protéine).

### 8.2 Table de référence (Annexe A — profils AAFCO/FEDIAF, DM)

⚠ Valeurs à verrouiller sur l'édition retenue. Valeurs adultes entretien (base sèche) :

| Nutriment | Min (DM) | Max (DM) | Gravité si < min | Risque | Orientation |
|---|---|---|---|---|---|
| Protéines brutes | 26 % | — | CRITIQUE | fonte musculaire, carence AA | oui |
| Lipides | 9 % | — | MAJEUR | déficit énergie/AGE | non |
| Acide linoléique | 0.5 % | — | MINEUR | peau/pelage | non |
| Acide arachidonique | 0.02 % | — | MAJEUR | reproduction/peau (carnivore strict) | non |
| Taurine (croquette) | 0.10 % | — | CRITIQUE | cardiomyopathie dilatée, cécité | oui |
| Taurine (pâtée) | 0.20 % | — | CRITIQUE | idem | oui |
| Calcium | 0.6 % | 2.5 % | MAJEUR (min) / MAJEUR (max) | os / minéralisation | oui si hors bornes |
| Phosphore | 0.5 % | 1.6 % | MAJEUR | os ; rénal si excès | oui si RENALE |
| Ratio Ca:P | 1.0 | 2.0 | MAJEUR | métabolisme osseux | non |
| Sodium | 0.2 % | — | MINEUR | équilibre hydrique ; à surveiller si CARDIAQUE | oui si CARDIAQUE |
| Potassium | 0.6 % | — | MAJEUR | hypokaliémie | oui |
| Magnésium | 0.04 % | 0.10 % (indic.) | MINEUR | urinaire (struvite si excès) | oui si URINAIRE |
| Vitamine A | 3 332 UI/kg | 333 300 UI/kg | MAJEUR | vision/peau ; toxicité si excès | oui si hors bornes |
| Vitamine D | 280 UI/kg | 30 080 UI/kg | MAJEUR | os ; toxicité si excès | oui si hors bornes |
| Vitamine E | 40 UI/kg | — | MINEUR | antioxydant | non |
| Thiamine B1 | 5.6 mg/kg | — | MAJEUR | neuro | oui |
| Riboflavine B2 | 4.0 mg/kg | — | MINEUR | — | non |
| Niacine B3 | 60 mg/kg | — | MAJEUR | carnivore strict (pas de synthèse) | non |
| Pyridoxine B6 | 4.0 mg/kg | — | MINEUR | — | non |
| Cobalamine B12 | 0.02 mg/kg | — | MINEUR | — | non |

> Sources des seuils : AAFCO *Cat Food Nutrient Profiles* (adulte maintenance, base sèche) et
> FEDIAF 2020 (profils actif/inactif). Protéine 26 %, lipides 9 %, taurine 0,10/0,20 %
> confirmés. Les vitamines A/D min et max proviennent de la table AAFCO adulte.

### 8.3 Algorithme

```
POUR chaque nutriment n de la table :
    v = valeurDM(aliment, n)
    SI v est manquante → Drapeau(INFO, "donnée non déclarée", orienter=n.critique)
    SINON SI v < n.min → Drapeau(n.graviteMin, message.min, recommandation, n.orienter)
    SINON SI n.max ≠ ∅ ET v > n.max → Drapeau(n.graviteMax, message.max, orienter)
SI ratioCaP hors [1.0,2.0] → Drapeau(MAJEUR, "ratio Ca:P déséquilibré")
```

---

## 9. Calcul du score nutritionnel (RG-130 → RG-149)

Score global ∈ [0,100], déterministe.

### 9.1 Sous-scores

**a) Score énergétique `SE` (0-30)** — adéquation de l'énergie de l'aliment au besoin.
```
rationTheorique = MER × 100 / ME
// on récompense une densité qui donne une ration "raisonnable" (ni trop, ni trop peu)
écart = |ME - ME_ideal| / ME_ideal    où ME_ideal = MER × 100 / rationCible
rationCible (RG-131) = 55 g/j pour un adulte 4 kg, mise à l'échelle par MER
SE = 30 × max(0, 1 - écart)           // borné [0,30]
```
> Simplification acceptée (RG-132) : à défaut de rationCible fiable, `SE = 30` si l'aliment
> correspond au bon `type`/stade et n'a aucun drapeau énergétique, sinon dégressif.

**b) Score nutritionnel `SN` (0-50)** — conformité aux profils (section 8).
```
SN = 50
POUR chaque Drapeau d de gravité :
    MINEUR   → SN -= 5
    MAJEUR   → SN -= 15
    CRITIQUE → SN -= 50   (voir cas bloquant RG-140)
SN = max(0, SN)
```

**c) Score stade de vie `SST` (0-20)**
```
SI aliment.stadeVie couvre chat.stade (TOUS, ou exact) → SST = 20
SINON SI proche (ADULTE↔SENIOR)                        → SST = 10
SINON (ex. CHATON nourri ADULTE)                       → SST = 0 + Drapeau MAJEUR
```

### 9.2 Score global et cas bloquants

```
scoreGlobal = SE + SN + SST                      // 0..100 (RG-135)

// Cas bloquants (RG-140) — plafonnent quel que soit le reste :
SI un Drapeau CRITIQUE (protéine < min, taurine < min) → scoreGlobal = min(scoreGlobal, 40); bloque=VRAI
SI aliment.therapeutique ET pas de prescription        → scoreGlobal = min(scoreGlobal, 30); bloque=VRAI (RG-141)
SI allergène présent dans aliment.ingredients          → scoreGlobal = min(scoreGlobal, 20); bloque=VRAI (RG-142)
SI stade incompatible (SST=0)                          → scoreGlobal = min(scoreGlobal, 50) (RG-143)
```

RG-144 (barème d'interprétation) : ≥ 85 excellent ; 70–84 bon ; 50–69 moyen ;
30–49 médiocre ; < 30 dangereux/inadapté.

---

## 10. Classement des aliments (RG-150 → RG-169)

```
// 1. Filtrage (RG-150)
candidats = catalogue.filtrer(a =>
      compatibleStade(a, chat)                      // RG-151
   ET (NON a.therapeutique OU prescriptionFournie)  // RG-152
   ET aucunAllergène(a, chat.allergenes)            // RG-153
)

// 2. Score de chaque candidat pour CE chat (section 9)
POUR a DANS candidats : a.score = calculScore(a, chat)

// 3. Tri (RG-160) — clés décroissantes successives (départage) :
trier candidats PAR
   score DESC,
   puis nbDrapeauxCritiques ASC,
   puis proteinesDM DESC,          // qualité protéique (RG-161)
   puis présenceTaurineConforme DESC,
   puis écartÉnergétique ASC,
   puis prix ASC                    // départage final économique (RG-162)
```

RG-163 : ne jamais classer devant l'actuel un aliment de score inférieur ou égal.
RG-164 : exclure du classement tout aliment `bloque = VRAI` sauf s'il s'agit de l'aliment actuel (affiché pour comparaison, marqué « à éviter »).

---

## 11. Recommandation (RG-170 → RG-179)

```
scoreActuel = calculScore(alimentActuel, chat)     // RG-170
classés = classerAliments(catalogue, chat)
top3 = classés.filtrer(a => a.score > scoreActuel).limiter(3)   // RG-171

POUR a DANS top3 :
    gains = comparer(a, alimentActuel) :
        SI a.proteinesDM - actuel.proteinesDM ≥ 2 → "+X% protéines"
        SI |a.ME - MEideal| < |actuel.ME - MEideal| → "énergie mieux ajustée"
        SI actuel a Drapeau CRITIQUE corrigé par a → "corrige [nutriment]"
        SI a.prix < actuel.prix → "moins cher"
    a.justification = gains
```

RG-172 : si `top3` est vide (aucun aliment strictement meilleur), afficher « votre croquette
actuelle est déjà adaptée » **si** `scoreActuel ≥ 70`, sinon déclencher l'orientation (RG-173).
RG-174 : chaque recommandation affiche score, ration (g/j), répartition repas et justification.

---

## 12. Orientation vétérinaire — moteur de règles (RG-180 → RG-199)

| Règle | Déclencheur | Niveau risque | Urgence | Type de professionnel | Motif |
|---|---|---|---|---|---|
| RG-180 | `bcs ≤ 3` | MOYEN | sous 2 sem. | Vétérinaire | maigreur possible pathologique |
| RG-181 | `bcs ≥ 8` | MOYEN | sous 1 mois | Vétérinaire | obésité, plan de perte encadré |
| RG-182 | `pathologie ∈ {RENALE,DIABETE,URINAIRE,CARDIAQUE,HYPERTHYROIDIE}` | ÉLEVÉ | rapide | Vétérinaire / nutritionniste dipl. | aliment de prescription requis |
| RG-183 | Drapeau CRITIQUE (protéine/taurine < min) sur l'aliment actuel | ÉLEVÉ | rapide | Vétérinaire | risque carentiel avéré |
| RG-184 | `stade ∈ {CHATON,GESTATION,LACTATION}` | MOYEN | conseillé | Vétérinaire | besoins spécifiques |
| RG-185 | `stade = SENIOR` avec ≥ 1 pathologie | MOYEN | conseillé | Vétérinaire | polypathologie |
| RG-186 | écart ration recommandée vs actuelle > ±25 % | FAIBLE | information | Conseil / transition | transition alimentaire encadrée |
| RG-187 | aucune croquette du catalogue ≥ 70 | MOYEN | conseillé | Nutritionniste | besoin d'une formulation adaptée |
| RG-188 | `objectif ∈ {PERTE,PRISE}` | FAIBLE→MOYEN | suivi | Vétérinaire | suivi du plan de poids |
| RG-189 | allergie déclarée | MOYEN | conseillé | Vétérinaire | diagnostic d'éviction |

RG-190 : le niveau de risque global = max des règles déclenchées. RG-191 : afficher les motifs
cumulés et proposer un professionnel partenaire de la marketplace correspondant au `typePro`.
RG-192 : l'orientation ÉLEVÉ s'affiche **avant** la recommandation d'aliment (priorité santé).

---

## 13. Pseudo-code complet

```
FONCTION analyser(chat, alimentActuel, catalogue, prescription) :
    rapport = valider(chat, alimentActuel)                       // §3
    SI rapport.rejet : RETOURNER erreur(rapport)

    chat.stade      = corrigerStade(chat.ageMois)                // RG-040
    poidsCible      = calculPoidsCible(chat)                     // §4
    mer             = calculMER(chat, poidsCible)                // §5

    analyseActuel   = analyserAliment(alimentActuel, chat)       // §6-7
    drapeauxActuel  = detecterCarences(analyseActuel, chat)      // §8
    scoreActuel     = calculScore(alimentActuel, analyseActuel, drapeauxActuel, chat, mer) // §9
    rationActuel    = calculRation(mer, analyseActuel.ME, chat)  // §7

    classés         = classerAliments(catalogue, chat, mer, prescription) // §10
    top3            = genererRecommandations(classés, scoreActuel, alimentActuel, mer)     // §11
    orientation     = evaluerOrientationVeterinaire(chat, drapeauxActuel, rationActuel, classés) // §12

    RETOURNER Resultat(scoreActuel, rationActuel, drapeauxActuel, top3, orientation, AVERTISSEMENT_RG000)

FONCTION calculPoidsCible(chat) :                                // §4
    excès = chat.bcs - 5
    SI chat.bcs entre 4 et 5 : pc = chat.poidsActuelKg
    SINON SI chat.bcs ≥ 6 :    pc = chat.poidsActuelKg / (1 + 0.10*excès)
    SINON :                    pc = chat.poidsActuelKg * (1 + 0.10*(5-chat.bcs))
    RETOURNER borner(pc, race.min, race.max)

FONCTION calculMER(chat, poidsCible) :                           // §5
    f = choisirFacteurFEDIAF(chat)                               // table C-021, RG-060
    RETOURNER f * puissance(poidsCible, 0.67)

FONCTION calculEM(aliment) :                                     // §6
    SI aliment.energieDeclaree plausible : RETOURNER aliment.energieDeclaree
    ena = 100 - aliment.proteines - aliment.lipides - aliment.fibres - aliment.cendres - aliment.humidite
    SI ena < 0 : LEVER erreur
    RETOURNER 3.5*aliment.proteines + 8.5*aliment.lipides + 3.5*ena

FONCTION calculRation(mer, me, chat) :                           // §7
    r = arrondi(mer * 100 / me, 1)
    nbRepas = choisirNbRepas(chat)
    RETOURNER Ration(r, nbRepas, arrondi(r/nbRepas,1))

FONCTION detecterCarences(analyse, chat) :                       // §8
    profil = profilPourStade(chat.stade)
    drapeaux = []
    POUR n DANS profil.nutriments :
        v = analyse.dm[n]
        SI v manquante : drapeaux += Drapeau(INFO, n, orienter=n.critique)
        SINON SI v < n.min : drapeaux += Drapeau(n.graviteMin, n, orienter=n.orienter)
        SINON SI n.max ET v > n.max : drapeaux += Drapeau(n.graviteMax, n, orienter=vrai)
    SI ratioCaP(analyse) hors [1,2] : drapeaux += Drapeau(MAJEUR, "Ca:P")
    RETOURNER drapeaux

FONCTION calculScore(aliment, analyse, drapeaux, chat, mer) :    // §9
    se  = scoreEnergetique(analyse.ME, mer, chat)
    sn  = scoreNutritionnel(drapeaux)
    sst = scoreStade(aliment, chat)
    s   = se + sn + sst
    SI existeDrapeau(drapeaux, CRITIQUE) : s = min(s,40); bloque=vrai
    SI aliment.therapeutique ET NON prescription : s = min(s,30); bloque=vrai
    SI allergène(aliment, chat) : s = min(s,20); bloque=vrai
    SI sst == 0 : s = min(s,50)
    RETOURNER Score(s, se, sn, sst, bloque)

FONCTION classerAliments(catalogue, chat, mer, prescription) :  // §10
    c = catalogue.filtrer(compatibleStade ET (nonThérapeutique OU prescription) ET sansAllergène)
    POUR a DANS c : a.score = calculScore(a, analyserAliment(a,chat), detecterCarences(...), chat, mer)
    RETOURNER trier(c, [score DESC, critiques ASC, protDM DESC, taurineOK DESC, écartE ASC, prix ASC])

FONCTION genererRecommandations(classés, scoreActuel, actuel, mer) : // §11
    top = classés.filtrer(a -> a.score > scoreActuel).limiter(3)
    POUR a DANS top : a.gains = comparer(a, actuel); a.ration = calculRation(mer, a.ME, chat)
    RETOURNER top

FONCTION evaluerOrientationVeterinaire(chat, drapeaux, ration, classés) : // §12
    motifs = []; niveau = FAIBLE
    POUR règle DANS REGLES_ORIENTATION :
        SI règle.declencheur(chat, drapeaux, ration, classés) :
            motifs += règle.motif ; niveau = max(niveau, règle.niveau)
    RETOURNER Orientation(motifs.nonVide, niveau, urgence(niveau), typePro(motifs), motifs)
```

---

## 14. Diagrammes Mermaid

### 14.1 Flowchart global
```mermaid
flowchart TD
    A[Profil chat] --> B{Validation}
    B -- rejet --> Z[Erreur + messages]
    B -- ok --> C[Poids cible BCS+race]
    C --> D[MER = facteur x poidsCible^0.67]
    E[Aliment: ME Atwater modifié] --> F[Ration g/j]
    D --> F
    E --> G[Analyse nutriments DM]
    G --> H[Détection carences]
    H --> I[Score 0-100]
    D --> I
    I --> J[Classement catalogue]
    J --> K[Top 3 recommandations]
    H --> L[Orientation vétérinaire]
    K --> M[Résultat]
    L --> M
```

### 14.2 Diagramme de séquence
```mermaid
sequenceDiagram
    participant U as Utilisateur
    participant API as MoteurNutrition
    participant CAT as Catalogue
    U->>API: profil chat + aliment actuel
    API->>API: valider()
    API->>API: calculPoidsCible()
    API->>API: calculMER()
    API->>API: calculEM() + calculRation()
    API->>API: detecterCarences()
    API->>API: calculScore(actuel)
    API->>CAT: lire aliments compatibles
    CAT-->>API: candidats
    API->>API: classerAliments() + genererRecommandations()
    API->>API: evaluerOrientationVeterinaire()
    API-->>U: score, ration, top3, orientation, avertissement
```

### 14.3 Diagramme d'activité
```mermaid
flowchart TD
    S([Début]) --> V{Données valides ?}
    V -- non --> R[Retour erreurs] --> E([Fin])
    V -- oui --> PC[Poids cible] --> MER[MER]
    MER --> ME[ME aliment] --> RAT[Ration]
    RAT --> NUT[Analyse + carences]
    NUT --> SC[Score]
    SC --> CL[Classement] --> RC[Recommandations]
    NUT --> OR{Déclencheur orientation ?}
    OR -- oui --> ORV[Orientation vété]
    OR -- non --> FIN[Assembler résultat]
    RC --> FIN
    ORV --> FIN --> E
```

### 14.4 Arbre de décision (orientation)
```mermaid
flowchart TD
    A{BCS} -->|<=3| V1[Vété - maigreur]
    A -->|>=8| V2[Vété - obésité]
    A -->|4-7| B{Pathologie ?}
    B -->|rénale/diabète/urinaire/cardiaque| V3[Vété/nutritionniste - prescription]
    B -->|non| C{Drapeau CRITIQUE ?}
    C -->|oui| V4[Vété - carence]
    C -->|non| D{Stade spécial ?}
    D -->|chaton/gestation/lactation| V5[Vété - besoins spécifiques]
    D -->|non| E{Catalogue < 70 ?}
    E -->|oui| V6[Nutritionniste]
    E -->|non| OK[Pas d'orientation obligatoire]
```

### 14.5 Diagramme de classes
```mermaid
classDiagram
    class Chat{ +Race race +int ageMois +Sexe sexe +float poidsActuelKg +int bcs +StatutRepro statut +EtatPhysio etat +Activite activite +Set~Pathologie~ pathologies +Set~string~ allergenes +Objectif objectif +Stade stade }
    class Aliment{ +string id +Type type +Stade stadeVie +bool therapeutique +float proteines +float lipides +float fibres +float humidite +float cendres +float taurine +float calcium +float phosphore +float vitamineA +float vitamineD +float prix +List~string~ ingredients }
    class MoteurNutrition{ +analyser() +calculPoidsCible() +calculMER() +calculEM() +calculRation() +detecterCarences() +calculScore() +classerAliments() +genererRecommandations() +evaluerOrientationVeterinaire() }
    class Score{ +int global +int energetique +int nutritionnel +int stade +bool bloque }
    class Drapeau{ +string nutriment +float valeur +Gravite gravite +string message +bool orienter }
    class Orientation{ +bool declenchee +Niveau niveau +string urgence +string typePro +List~string~ motifs }
    MoteurNutrition --> Chat
    MoteurNutrition --> Aliment
    MoteurNutrition --> Score
    MoteurNutrition --> Drapeau
    MoteurNutrition --> Orientation
```

### 14.6 Diagramme d'états (objectif de poids)
```mermaid
stateDiagram-v2
    [*] --> Maintien: BCS 4-5
    [*] --> Perte: BCS >=6
    [*] --> Prise: BCS <=3
    Perte --> Maintien: poids cible atteint
    Prise --> Maintien: poids cible atteint
    Maintien --> Perte: reprise de poids
    Maintien --> Prise: amaigrissement
    Perte --> [*]
    Prise --> [*]
    Maintien --> [*]
```

---

## 15. Cas de tests (≥ 30 scénarios)

Format : `ID | profil | aliment | MER attendu | ME attendu | ration | score | reco | orientation`.
Les MER sont calculés avec `FACTEUR × poidsCible^0.67` ; ME avec Atwater modifié.

| ID | Profil chat | Aliment | MER (kcal/j) | ME (kcal/100g) | Ration | Score | Orientation |
|---|---|---|---|---|---|---|---|
| T01 | Adulte stérilisé actif, EU 4.5 kg, BCS 5 | 32/14, taurine 0.12 | 75×4.5^0.67≈205 | 353 | 58 g | 85+ | aucune |
| T02 | Adulte entier actif, 4 kg, BCS 5 | idem | 100×4^0.67≈252 | 353 | 71 g | 80+ | aucune |
| T03 | Adulte stérilisé inactif, 5 kg, BCS 6 | 30/12 | 60×poidsCible(4.55)^0.67≈166 | 330 | 50 g | 70+ | RG-186 possible |
| T04 | Chaton 3 mois, 1.5 kg | croquette CHATON 34/18 | 200×1.5^0.67≈262 | 400 | 66 g, 4 repas | 80+ | RG-184 |
| T05 | Chaton 8 mois, 3 kg | ADULTE 30/12 | 130×3^0.67≈271 | 330 | 82 g | ≤50 (stade) | RG-184 |
| T06 | Sénior 13 ans stérilisé, 4 kg, BCS 4 | SENIOR 30/11 | 65×4^0.67≈164 | 325 | 50 g | 80+ | aucune |
| T07 | Sénior 14 ans + rénale, 3.8 kg | croquette standard 32/14 | 65×3.8^0.67≈158 | 350 | 45 g | ≤40 (P élevé) | RG-182/185 ÉLEVÉ |
| T08 | Obèse BCS 9, 7 kg (cible 4.9) stérilisé | 30/10 | 60×4.9^0.67≈174 | 320 | 54 g | var | RG-181 |
| T09 | Maigre BCS 2, 2.5 kg (cible 3.25) | 32/16 | 100×3.25^0.67≈220 | 370 | 59 g | var | RG-180 MOYEN |
| T10 | Gestation semaine 7, 4 kg | croissance 34/18 | 130×4^0.67≈328 | 400 | 82 g | 80+ | RG-184 |
| T11 | Lactation 4 chatons, 4 kg | croissance 36/20 | 100×(1+0.25×4)×4^0.67≈504 | 410 | 123 g | 80+ | RG-184 |
| T12 | Diabétique stérilisé 5 kg, BCS 6 | thérapeutique diabète, sans prescription | 60×4.55^0.67≈166 | 330 | 50 g | ≤30 (RG-141) | RG-182 ÉLEVÉ |
| T13 | idem T12 avec prescription | thérapeutique diabète | 166 | 330 | 50 g | 80+ | RG-182 (suivi) |
| T14 | Allergie poulet, 4 kg | croquette au poulet | 205 | 350 | 59 g | ≤20 (RG-142) | RG-189 |
| T15 | Adulte 4 kg | croquette 18 % prot (sous min) | 205 | 320 | 64 g | ≤40 (CRITIQUE) | RG-183 ÉLEVÉ |
| T16 | Adulte 4 kg | croquette sans taurine déclarée | 205 | 350 | 59 g | INFO taurine | RG-183 si absente |
| T17 | Adulte 4 kg | croquette taurine 0.05 % (<0.10) | 205 | 350 | 59 g | ≤40 | RG-183 ÉLEVÉ |
| T18 | Adulte 4 kg | Ca:P = 0.7 (déséquilibré) | 205 | 350 | 59 g | −15 (MAJEUR) | selon gravité |
| T19 | Adulte 4 kg | vitamine A 400 000 UI/kg (>max) | 205 | 350 | 59 g | MAJEUR max | RG hors bornes |
| T20 | Adulte 4 kg | excellente 40/16 taurine 0.2 | 205 | 380 | 54 g | ≥90 | aucune |
| T21 | Adulte 4 kg | médiocre 24/8, fibres 8 | 205 | 300 | 68 g | 45-55 | RG-187 si catalogue faible |
| T22 | Adulte 4 kg | dangereuse 15/6 sans taurine | 205 | 290 | 71 g | <30 | RG-183 |
| T23 | Urinaire, 4.5 kg, Mg 0.12 % (excès) | croquette standard | 75×4.5^0.67≈205 | 350 | 59 g | MAJEUR Mg | RG-182 |
| T24 | Cardiaque, 4 kg, sodium élevé | croquette 0.6 % Na | 75×4^0.67≈189 | 350 | 54 g | Na signalé | RG-182 |
| T25 | Adulte 4 kg, actif imposé | croquette 32/14 | 100×4^0.67≈252 | 353 | 71 g | 85 | aucune |
| T26 | Maine Coon stérilisé 8 kg BCS 5 | 34/15 | 75×8^0.67≈300 | 360 | 83 g | 85 | aucune |
| T27 | Singapura stérilisé 2.5 kg BCS 5 | 32/14 | 75×2.5^0.67≈139 | 353 | 39 g | 85 | aucune |
| T28 | Adulte 4 kg, aucune croquette catalogue ≥70 | pauvre | 205 | 300 | 68 g | 55 | RG-187 MOYEN |
| T29 | Adulte 4 kg, écart ration +40 % vs actuelle | reco meilleure | 205 | 380 | 54 g | 88 | RG-186 |
| T30 | Poids 20 kg saisi (erreur) | — | — | — | — | — | REJET RG-010 |
| T31 | BCS 12 (erreur) | — | — | — | — | — | REJET RG-011 |
| T32 | Mâle « gestation » (incohérent) | — | — | — | — | — | REJET RG-014 |

> Les valeurs numériques (MER/ration) sont des attendus de référence pour les tests
> automatisés ; toute implémentation doit les reproduire à ±1 unité près (arrondis RG-081).

---

## Annexe A — Constantes et sources

| Réf | Constante | Valeur | Source |
|---|---|---|---|
| C-001 | Seuil sénior | 132 mois (11 ans) | AAHA/AAFP 2021 |
| C-010 | Poids par point BCS > 5 | +10 % / point | WSAVA BCS 9 points |
| C-020 | Exposant métabolique félin | 0.67 | NRC 2006 ; FEDIAF 2020 |
| C-021 | Facteurs MER (52-65/75/100…) | table §5.2 | FEDIAF 2020 ; NRC 2006 ; WSAVA |
| C-030 | Atwater modifié | 3.5 / 8.5 / 3.5 kcal/g | FEDIAF |
| C-040 | Protéine min adulte | 26 % DM | AAFCO ; FEDIAF |
| C-041 | Lipides min | 9 % DM | AAFCO ; FEDIAF |
| C-042 | Taurine min | 0.10 % (sec) / 0.20 % (humide) DM | AAFCO ; NRC |
| C-043 | Calcium / Phosphore | 0.6 % / 0.5 % min ; Ca:P 1-2 | AAFCO |
| C-044 | Vitamine A / D | 3 332 / 280 UI/kg min ; 333 300 / 30 080 max | AAFCO adulte |

## Sources

- [NRC 2006 — énergie d'entretien chat (British Journal of Nutrition)](https://www.cambridge.org/core/journals/british-journal-of-nutrition/article/energy-requirements-of-adult-cats/225A91E97C8B94CAB4A5BF0646EFA2A2)
- [FEDIAF Nutritional Guidelines 2020 (PDF)](https://www.ivh-online.de/fileadmin/ivh/user_upload/Branchenleitlinien/FEDIAF_Nutritional_Guidelines_2020_20200917.pdf)
- [Besoin d'entretien après stérilisation −25 % (PubMed)](https://pubmed.ncbi.nlm.nih.gov/22005410/)
- [Neutering & nutritional management, WSAVA (Nutrition Research Reviews)](https://www.cambridge.org/core/journals/nutrition-research-reviews/article/neutering-in-dogs-and-cats-current-scientific-evidence-and-importance-of-adequate-nutritional-management/EE9069F2CF1060CB2D5D65460BA8E8E1)
- [AAHA/AAFP Feline Life Stage Guidelines 2021 — nutrition](https://www.aaha.org/resources/2021-aaha-aafp-feline-life-stage-guidelines/nutrition-and-weight-young-adult-cats/)
- [Merck Veterinary Manual — Nutritional Requirements of Small Animals](https://www.merckvetmanual.com/management-and-nutrition/nutrition-small-animals/nutritional-requirements-of-small-animals)
- [AAFCO / FEDIAF nutrient profiles (min protéine 26 %, taurine, vitamines)](https://kb.catfoodcentral.co/aafco-nutritional-guidelines)
