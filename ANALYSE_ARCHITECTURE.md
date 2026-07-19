# Analyse du Projet "3 Petit Chats"

**Stack:** React 18 + TypeScript (frontend) | Symfony 6.2 + PHP 8.1 (backend) | MySQL | Docker
**Objectif:** Plateforme d'analyse nutritionnelle de croquettes pour chats
**Public cible:** Propriétaires de chats
**Date d'analyse:** 2026-06-10

---

## 1. COMPRÉHENSION & FONCTIONNEMENT

### Vue d'ensemble

L'application est un **outil de recommandation nutritionnelle pour chats**. Un utilisateur renseigne le profil de son chat (race, âge, activité, stérilisation, morphologie) et sélectionne une marque de croquettes. Le backend calcule ensuite si la composition nutritionnelle du produit est adaptée aux besoins spécifiques de ce chat.

### Flux de données principal

```
Utilisateur (navigateur)
    │
    ├── Étape 1 → Sélectionne une marque → GET /api/v1/brand
    │            Sélectionne un produit  → GET /api/v1/croquette_by_brand/{brand}
    │            (ou propose un produit) → POST /api/v1/croquette/motion
    │
    ├── Étape 2 → Sélectionne une race   → GET /api/v1/cats
    │            (ou propose une race)   → POST /api/v1/cats
    │
    ├── Étape 3 → Renseigne les
    │            caractéristiques du chat
    │            → Soumet le formulaire
    │
    └── Résultat → POST /api/v1/analyse/{productId}
                   AnalyserCroquette.php calcule:
                   - Besoins énergétiques journaliers
                   - Comparaison nutriment par nutriment
                   - Score / statut par catégorie
                   - Ration quotidienne recommandée en grammes
                   ← Affichage des résultats avec barres colorées
```

---

## 2. SYNTHÈSE DE L'ARCHITECTURE

### Type d'architecture : Monolithe modulaire + SPA découplée

```
┌─────────────────────────────────────────────────────┐
│                   Docker Compose                     │
│                                                     │
│  ┌───────────────┐        ┌─────────────────────┐  │
│  │  React 18 SPA │        │  Symfony 6.2 API    │  │
│  │  (port 3100)  │──HTTP──│  (port 8642)        │  │
│  │               │  Axios │                     │  │
│  │  Redux Toolkit│        │  Controllers        │  │
│  │  Custom Hooks │        │  Entities (Doctrine)│  │
│  │  Material-UI  │        │  AnalyserCroquette  │  │
│  └───────────────┘        └──────────┬──────────┘  │
│                                      │              │
│                            ┌─────────▼──────────┐  │
│                            │    MySQL DB         │  │
│                            └────────────────────┘  │
└─────────────────────────────────────────────────────┘
```

### Modules principaux

| Module | Localisation | Rôle |
|--------|-------------|------|
| **AnalyserCroquette** | `php/src/Controller/Helpers/Analyser/` | Moteur de calcul nutritionnel (2381 lignes) |
| **Controllers** | `php/src/Controller/` | Endpoints REST (Cat, Brand, Croquette, Analyse) |
| **Entities** | `php/src/Entity/` | Modèles ORM Doctrine (Produit, Cat, Brand, Characteristic) |
| **Analyse (page)** | `reactJs/src/pages/Analyse/` | Page principale, orchestration du formulaire multi-étapes |
| **API hooks** | `reactJs/src/api/` | Couche d'accès aux données (Axios) |
| **Custom hooks** | `reactJs/src/hook/` | Gestion d'état du formulaire et du stepper |
| **Store Redux** | `reactJs/src/store/` | État global (auth, identity, register) |

---

## 3. CRITIQUES POSITIVES

### Architecture & Design

- **Séparation claire frontend/backend** : le découplage React/Symfony via une API REST est un bon choix, facilitant la maintenance et l'évolution indépendante des deux couches.
- **Custom hooks bien pensés** : `useFormValues`, `useStepTracker`, `useAnalyse` encapsulent proprement la logique métier du formulaire multi-étapes. C'est une bonne pratique React moderne.
- **Infrastructure Docker** : le `docker-compose.yml` avec Apache, MySQL, phpMyAdmin, MailDev est une configuration complète pour l'environnement de dev.
- **AbstractController** : la centralisation de la logique de formatage des réponses HTTP dans une classe de base évite la duplication dans chaque contrôleur.
- **Workflow de validation** : le flag `validate` sur les entités Cat/Produit pour les soumissions utilisateur est une approche pragmatique et sécurisée pour la modération du contenu.

### Choix techniques

- **Doctrine ORM + entités bien modélisées** : les relations `Brand → Produit → Characteristic` (1:1 pour les valeurs nutritionnelles) reflètent correctement le domaine métier.
- **Formik + Yup** : choix pertinent pour la gestion de formulaires complexes avec validation.
- **JWT via LexikBundle** : approche standard et éprouvée pour l'auth stateless dans Symfony.
- **TypeScript activé** : le strict mode TypeScript est configuré, ce qui améliore la robustesse du frontend.

---

## 4. CRITIQUES CONSTRUCTIVES & AXES D'AMÉLIORATION

### P0 — Critique / Sécurité

**1. Secrets exposés dans le dépôt git**
```
# php/.env (commité en dur)
JWT_PASSPHRASE=14fd79cf5ebe879c9de524e7d8bca75c
DATABASE_URL=mysql://root:@...
```
**Risque majeur** : ces valeurs ne doivent JAMAIS être dans git. Utiliser `.env.local` (ignoré par git) et des variables d'environnement injectées en CI/CD.

**2. Adresse IP de production hardcodée dans le code frontend**
```tsx
// Dans les fichiers api/
const BASE_URL = "http://15.188.23.24:8642/api/v1"
```
Une adresse IP de serveur de production exposée dans un repo public est une surface d'attaque. Utiliser `REACT_APP_API_URL` via `.env`.

**3. Pas d'authentification sur les endpoints d'écriture**
Les routes `POST /cats`, `POST /croquette/motion` semblent accessibles sans JWT. N'importe qui peut spammer la base de données avec du contenu non validé.

---

### P1 — God Object / Code Smell majeur

**`AnalyserCroquette.php` (2381 lignes)**

C'est le problème architectural le plus sérieux. Ce fichier viole massivement le **principe de responsabilité unique (SRP)**. Il devrait être découpé en services spécialisés :

```
// Refactoring proposé
Services/
├── EnergyCalculatorService.php      # Calcul des besoins énergétiques
├── NutrimentEvaluatorService.php    # Évaluation par nutriment
├── RationCalculatorService.php      # Calcul des rations quotidiennes
├── CatProfileNormalizerService.php  # Normalisation du profil chat
└── AnalysisScoringService.php       # Agrégation des scores
```

Ce refactoring rendrait le code **testable unitairement** (aujourd'hui impossible sur 2381 lignes).

---

### P2 — Incohérences architecturales

**4. `AnalyserCroquette` placé dans `Controller/Helpers/`**
La logique métier (calculs nutritionnels) ne doit pas résider dans le layer Controller. Elle appartient dans `src/Service/` ou `src/Domain/`.

**5. Redondance des outils de gestion d'état**
Le projet utilise simultanément :
- **Redux Toolkit** (authSlice, registerSlice...)
- **React Query** (listé en dépendances)
- **Custom Axios hooks** (useAnalyse, useBrandList...)

Il faut choisir un seul pattern. React Query + hooks Axios customs suffit largement sans Redux pour une app de cette taille.

**6. Slices Redux inexploitées**
`registerSlice`, `identitySlice`, `contactSlice` existent mais ne semblent jamais être alimentées depuis l'UI. Code mort à supprimer.

**7. Dépendances redondantes**
```json
"moment": "^2.29.4",      // 66 kB gzippé
"date-fns": "^2.29.2",    // À choisir et n'utiliser qu'un seul
"@react-google-maps/api": "^2.12.1"  // Apparemment non utilisé
```

---

### P3 — Qualité du code & Maintenabilité

**8. Zéro test automatisé**
Aucun fichier de test côté PHP (PHPUnit) ni côté React (Jest/RTL) n'a été détecté. C'est critique pour un moteur de calcul nutritionnel où une régression silencieuse peut produire de mauvaises recommandations.

**Priorité haute** : tester `AnalyserCroquette` avec des cas documentés (chat stérilisé adulte sédentaire VS chaton actif non stérilisé).

**9. Convention de nommage incohérente**
```
FieldCroquetteComponent.tsx  // PascalCase ✓
fieldRaceComponent.tsx       // camelCase ✗
```
Choisir une convention et l'appliquer uniformément.

**10. `3PetitChatsAPI.tsx` vide**
Ce fichier est vide — prévu comme service centralisé mais jamais implémenté.
Soit l'implémenter (centraliser toutes les URLs de base), soit le supprimer.

**11. Composants de layout commentés**
`SideBar`, `NavBar`, `Footer` sont importés et commentés partout. Si non utilisés, les retirer des imports pour réduire le bundle.

**12. Duplication de `race_list.tsx`**
Le fichier `race_list.tsx` apparaît deux fois dans `helpers/`. Nettoyer la duplication.

---

## Tableau de priorisation

| Priorité | Action | Impact |
|----------|--------|--------|
| **P0** | Sortir les secrets du repo, utiliser `.env.local` | Sécurité critique |
| **P0** | Externaliser `BASE_URL` en variable d'env | Sécurité + config |
| **P0** | Protéger les routes POST avec JWT | Sécurité |
| **P1** | Découper `AnalyserCroquette.php` en services | Maintenabilité |
| **P1** | Déplacer la logique dans `src/Service/` | Architecture |
| **P1** | Écrire des tests unitaires sur l'analyse | Fiabilité |
| **P2** | Choisir un seul pattern de fetching (React Query ou hooks custom) | Cohérence |
| **P2** | Supprimer les slices Redux mortes | Bundle size |
| **P3** | Supprimer `moment.js`, harmoniser le nommage | Qualité |
| **P3** | Implémenter ou supprimer `3PetitChatsAPI.tsx` | Propreté |

---

> **Conclusion** : le projet a une base fonctionnelle solide avec un vrai domaine métier (le moteur de calcul est non trivial). Les deux chantiers urgents sont la **sécurité** (secrets dans git, IP exposée) et le **refactoring du God Object** `AnalyserCroquette.php`, qui est à la fois le coeur de l'application et son point de fragilité le plus important.
