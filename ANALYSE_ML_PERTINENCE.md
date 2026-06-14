# Pertinence d'un modèle ML pour `AnalyserCroquette`

**Date :** 2026-06-10

---

## Réponse courte

**Pour le calcul nutritionnel de base : NON.**
Les formules (BEE, EM, digestibilité) sont de la **science vétérinaire établie et déterministe**.
Un modèle ML ne ferait que réapprendre des équations connues avec une précision moindre et sans explicabilité.

**Pour certaines couches autour : OUI, mais pas de l'entraînement from scratch.**

---

## Découpage du problème

```
Niveau 1 : Calcul nutritionnel          → Formules vétérinaires (garder + corriger)
Niveau 2 : Interprétation du résultat   → LLM (Claude API) ← valeur ajoutée réelle
Niveau 3 : Recommandation de produit    → Système de recommandation (si données suffisantes)
Niveau 4 : Prédiction poids idéal       → Régression simple (si dataset disponible)
```

---

## Suggestions concrètes

### Option 1 — LLM via API (valeur immédiate, zéro training)

Remplacer le `getCommentaire()` rigide par un appel **Claude API** qui génère une explication
personnalisée et riche à partir des outputs du moteur de calcul.

```
Moteur de calcul (PHP)
    ↓
{
  race: "Maine Coon", age: "3-10 ans",
  sterilise: true, activite: "Modéré",
  EM: 342 kcal/100g, BE: 380 kcal/j,
  QJ: 111g/j,
  nutriments: { proteine: 32%, lipide: 15%, ENA: 18% },
  scores: { proteine: true, lipide: true, ENA: false }
}
    ↓
Claude API (claude-sonnet-4-6)
    ↓
"Ces croquettes couvrent bien les besoins en protéines et lipides de votre
 Maine Coon adulte stérilisé. Cependant, avec 18% de glucides, la teneur
 en ENA est légèrement élevée pour un chat carnivore strict. La ration
 recommandée est de 111g/jour, à distribuer en 2 repas..."
```

**Avantages :**
- Zéro donnée d'entraînement nécessaire
- Intégrable en quelques heures
- Explications dynamiques, contextualisées, en langage naturel
- Peut intégrer des conseils sur la stérilisation, la race, l'âge

---

### Option 2 — Système de recommandation (quand vous aurez des données)

Une fois que l'app a suffisamment d'utilisateurs, un modèle de **filtrage collaboratif**
ou **content-based filtering** peut recommander les meilleurs produits pour un profil donné.

```
Données nécessaires :
  - Profil chat (race, âge, activité, morphologie, stérilisé)
  - Produit sélectionné
  - Feedback utilisateur (note, re-achat, signalement)

Modèle : Matrix Factorization, ou embeddings + similarité cosinus
```

**Seuil minimal estimé : ~5000 interactions utilisateurs documentées.**
En dessous, les formules vétérinaires restent plus fiables.

---

### Option 3 — Régression pour le poids idéal par race

Le bug #5 (poids hardcodé à 4 kg) pourrait être corrigé avec un **simple modèle de régression**
entraîné sur le `$weightList` existant + données publiques vétérinaires.

```
Input  : race, âge (mois), sexe, morphologie
Output : poids_ideal_estimé (kg)

Modèle : Random Forest ou XGBoost sur ~200 races
Dataset : données publiques TICA/GCCF + $weightList existant
```

Honnêtement, une **lookup table enrichie** (ce que le `$weightList` est presque déjà)
suffit probablement pour ce cas.

---

## Recommandations dans l'ordre

| Priorité | Action | Effort | Impact |
|----------|--------|--------|--------|
| **P0** | Corriger les 5 bugs du moteur actuel | 1 jour | Résultats corrects immédiatement |
| **P1** | Intégrer Claude API pour les commentaires | 2-3 jours | Expérience utilisateur +++ |
| **P2** | Connecter `$weightList` au calcul BEE | 1 jour | Précision par race |
| **P3** | Système de reco collaboratif | 3-6 mois de collecte de données | Uniquement si trafic suffisant |

---

## Pourquoi éviter d'entraîner un modèle from scratch ici

1. **Pas de données labelisées** : il faudrait des milliers de paires
   `(profil_chat, croquette) → résultat_santé_réel`, ce qui nécessite un suivi vétérinaire longitudinal.

2. **Explicabilité obligatoire** : dans le domaine de la santé animale, l'utilisateur doit
   comprendre POURQUOI une croquette est recommandée. Un réseau de neurones est une boîte noire.

3. **Les formules sont correctes** : le problème n'est pas le modèle conceptuel, ce sont les
   bugs d'implémentation. Corriger les bugs est 100x plus rapide et plus fiable.

4. **Coût disproportionné** : entraîner, valider, maintenir un modèle custom pour remplacer
   5 équations vétérinaires connues n'a pas de ROI.

---

> **Conclusion** : le bon usage du ML ici c'est Claude API pour la couche langage,
> pas un modèle custom pour les calculs.
