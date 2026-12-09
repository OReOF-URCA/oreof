# Plaquette configurable Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Chaque composante choisit les informations affichées dans ses plaquettes et voit le PDF à côté des réglages.

**Architecture:** Le JSON `Composante::plaquette_rubriques` gagne une clé `champsMasques`. Les partiels Twig du PDF
testent la visibilité et le contenu de chaque champ. L'aperçu existant (vrai PDF Gotenberg) passe à côté des réglages
et se régénère après chaque enregistrement.

**Tech Stack:** Symfony 8, PHP 8.4, Twig, Stimulus, SortableJS, Gotenberg, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-08-plaquette-configuration-design.md`

## Global Constraints

- Branche `feat/plaquette-configuration`, créée depuis `fix/plaquette-droits-acces`.
- Commits : demander l'accord de l'utilisateur avant le premier.
- Consultation `SHOW`, modification `EDIT` et jeton CSRF `plaquette_<id composante>` (en-tête `X-CSRF-Token`).
- Aucune migration. Tout champ est visible par défaut.
- Aucun changement de style dans `templates/pdf/formation_plaquette.html.twig`.
- Préserver les `id`, `data-*`, contrôleurs et cibles Stimulus existants.
- Tests : `docker exec -w /var/www/oreofv2 -e APP_ENV=test oreof-web-v2 ./vendor/bin/phpunit <fichier>`.
- Échecs déjà présents avant ce travail : `RouteSmokeTest`, `FormationDeleteTest` et `ParcoursDeleteTest`
  (un test chacun). PHPStan : 9 erreurs préexistantes.

## Review Focus

- Texte riche visuellement vide (`<div><br></div>`, `&nbsp;`) : ni libellé ni titre de rubrique.
- Composante avec l'ancien JSON plat : mêmes rubriques masquées après le premier réglage d'un champ.
- Formation sans composante porteuse : le PDF se génère, tous les champs visibles.
- Formation à parcours sans aucun parcours : les rubriques formation ne doivent pas provoquer d'erreur.
- Plusieurs clics rapprochés : une seule régénération de l'aperçu, avec le dernier réglage.

---

### Task 1: Champs masqués sur la composante

**Files:**
- Modify: `src/Entity/Composante.php`
- Modify: `translations/communication.fr.yaml`
- Test: `tests/Unit/Entity/ComposantePlaquetteChampsTest.php`

**Interfaces — Produces:**
- `Composante::CHAMPS_PLAQUETTE` : `array<string, list<string>>`
- `getPlaquetteChampsMasques(): array` (rubrique vers liste des champs masqués)
- `togglePlaquetteChamp(string $rubrique, string $champ): static` (`\InvalidArgumentException` si inconnu)
- `resetPlaquetteChamps(string $section): static` (`'formation'` ou `'parcours'`)
- Traductions `champ.<rubrique>.<champ>`, domaine `communication`

Valeur exacte de la constante :

```php
public const CHAMPS_PLAQUETTE = [
    'identiteFormation' => ['accreditation', 'composantePorteuse', 'rncp', 'responsable', 'email'],
    'localisationFormation' => ['localisation', 'regimes', 'alternance', 'composantesInscription'],
    'presentationFormation' => ['contenu', 'resultats', 'rythme', 'precisionsRythme', 'objectifs'],
    'presentationParcours' => ['organisation', 'objectifs', 'resultats'],
    'descriptifParcours' => ['modalites', 'stages', 'projets', 'memoire', 'situationPro'],
    'localisationParcours' => ['localisation', 'regimes', 'alternance', 'inscription'],
    'inscription' => ['localisation', 'regimes', 'alternance', 'composantesInscription'],
    'etApres' => ['poursuites', 'debouches'],
    'contacts' => ['responsables', 'emails', 'secretariat', 'autresContacts'],
];
```

- [ ] **Step 1: Écrire les tests**

```php
public function testTousLesChampsSontVisiblesParDefaut(): void
{
    self::assertSame([], (new Composante())->getPlaquetteChampsMasques());
}

public function testToggleMasquePuisReaffiche(): void
{
    $c = (new Composante())->togglePlaquetteChamp('etApres', 'debouches');
    self::assertSame(['etApres' => ['debouches']], $c->getPlaquetteChampsMasques());
    self::assertSame([], $c->togglePlaquetteChamp('etApres', 'debouches')->getPlaquetteChampsMasques());
}

public function testChampInconnuRefuse(): void
{
    $this->expectException(\InvalidArgumentException::class);
    (new Composante())->togglePlaquetteChamp('etApres', 'inconnu');
}

public function testAncienFormatPlatConserve(): void
{
    $c = (new Composante())->setPlaquetteRubriques(['competences' => null]);
    $c->togglePlaquetteChamp('etApres', 'debouches');
    self::assertNull($c->getPlaquetteRubriquesParcours()['competences']);
}

public function testResetNeToucheQueSaSection(): void
{
    $c = (new Composante())
        ->togglePlaquetteChamp('identiteFormation', 'rncp')
        ->togglePlaquetteChamp('etApres', 'debouches')
        ->resetPlaquetteChamps('parcours');
    self::assertSame(['identiteFormation' => ['rncp']], $c->getPlaquetteChampsMasques());
}
```

- [ ] **Step 2: Lancer** `tests/Unit/Entity/ComposantePlaquetteChampsTest.php`. Attendu : échec, méthode absente.
- [ ] **Step 3: Implémenter** la constante et les trois méthodes. Stockage dans
  `plaquette_rubriques['champsMasques']` ; retirer la clé d'une rubrique dont la liste devient vide.
- [ ] **Step 4: Ajouter les traductions** `champ.<rubrique>.<champ>` pour chaque entrée, avec les libellés déjà
  utilisés dans les partiels `templates/pdf/plaquette/`.
- [ ] **Step 5: Relancer.** Attendu : 5 tests OK.
- [ ] **Step 6: Commit** `feat(plaquette): enregistrer les champs masqués par composante`

### Task 2: Contenu du PDF

**Files:**
- Modify: `src/Twig/AppExtension.php`
- Modify: `templates/pdf/formation_plaquette.html.twig`
- Modify: `templates/pdf/plaquette/_*.html.twig`
- Test: `tests/Integration/Twig/PlaquetteRenduTest.php`

**Interfaces:**
- Consumes: `Composante::getPlaquetteChampsMasques()`
- Produces: filtre Twig `texte_renseigne(string|\Stringable|null): bool`. Vrai s'il reste du texte après retrait des
  balises, entités et espaces (insécables compris), ou si le HTML contient une image.

- [ ] **Step 1: Écrire les tests** (`KernelTestCase`, entités en mémoire, rendu de
  `pdf/formation_plaquette.html.twig` avec `composante`, `formation`, `typeDiplome`, `rubriques`, `tParcours => []`) :
  - `testTexteRicheVideNonRenseigne` : `''`, `null`, `'<div><br></div>'`, `'&nbsp;'` donnent `false` ; `'<p>a</p>'` et
    `'<img src="x">'` donnent `true`.
  - `testChampMasqueAbsent` : débouches `'Métier X'`, champ masqué ; le HTML ne contient pas `Métier X`.
  - `testChampVideSansLibelleNiTitre` : poursuites et débouchés vides ; le HTML ne contient ni `Débouchés` ni
    `Et après ?`.
  - `testAucuneMentionErreur` : formation et parcours vides ; le HTML ne contient ni `Erreur` ni `erreur` ni
    `Non concerné`.
  - `testRubriquesFormationUneSeuleFois` : `hasParcours = true`, deux parcours, objectifs `'Objectif unique'` ;
    `substr_count` vaut 1.
  - `testSansComposante` : `composante => null` ; le rendu réussit.
  - `testSansParcours` : `hasParcours = true`, aucun parcours ; le rendu réussit.
- [ ] **Step 2: Lancer.** Attendu : échec, filtre inconnu.
- [ ] **Step 3: Implémenter le filtre.**
- [ ] **Step 4: Adapter chaque partiel.** Un champ s'affiche s'il n'est pas dans
  `masques.<rubrique>|default([])` et s'il a une valeur. `masques` vaut
  `composante ? composante.plaquetteChampsMasques : {}`. Règles :
  - Supprimer les valeurs de remplacement `Erreur`, `erreur`, `Non concerné`, `Non inscrit`, `Non précisé`,
    `Pas d'adresse` et la phrase `Aucune maquette configurée pour ce parcours.`.
  - Stages, projets, mémoire, situation professionnelle : `false` affiche toujours `Non` ; `null` n'affiche rien.
- [ ] **Step 5: Adapter le gabarit principal.**
  - Rendre chaque partiel dans une variable (`set rendu = include(...)`) et n'imprimer titre et carte que si
    `rendu|texte_renseigne`.
  - Si `formation.hasParcours`, imprimer les rubriques formation sur le premier parcours seulement
    (`loop.parent.loop.first` ou variable posée avant la boucle des rubriques). Sinon, comportement actuel.
- [ ] **Step 6: Relancer.** Attendu : 7 tests OK.
- [ ] **Step 7: Commit** `fix(plaquette): masquer les champs vides et afficher les rubriques formation`

### Task 3: Réglage des champs à l'écran

**Files:**
- Modify: `src/Controller/PlaquetteController.php`
- Modify: `templates/plaquette/_listeRubriques.html.twig`
- Modify: `assets/controllers/plaquette-rubriques_controller.js`
- Test: `tests/Functional/Controller/PlaquetteAccessTest.php`

**Interfaces:**
- Consumes: `togglePlaquetteChamp`, `resetPlaquetteChamps`, `CHAMPS_PLAQUETTE`
- Produces: action JSON `{section, action: 'toggleChamp', rubrique, champ}` sur
  `app_plaquette_rubriques_reorder` ; événement `plaquette-rubriques:saved` après tout enregistrement réussi

- [ ] **Step 1: Ajouter les tests**
  - `testEditeurMasqueUnChamp` : POST avec jeton, `etApres` / `debouches` ; réponse 200, puis
    `getPlaquetteChampsMasques()` relu en base vaut `['etApres' => ['debouches']]`.
  - `testChampInconnuOuMauvaiseSection` : champ `inconnu`, puis section `formation` avec rubrique `etApres` ;
    réponses 400.
  - Dans `testReadOnlyUserCanViewButCannotModify` : toutes les cases `input[data-champ]` ont `disabled`.
- [ ] **Step 2: Lancer.** Attendu : les nouveaux tests échouent.
- [ ] **Step 3: Contrôleur.** Ajouter l'action `toggleChamp` (400 si rubrique hors section ou champ inconnu) ;
  l'action `reset` appelle aussi `resetPlaquetteChamps($section)`.
- [ ] **Step 4: Vue.** Sous chaque rubrique réglable, un `<details data-rubrique-champs="<rubrique>">` avec une case
  par champ (`data-section`, `data-rubrique`, `data-champ`,
  `data-action="change->plaquette-rubriques#toggleChamp"`), `disabled` si `not peutModifier`.
- [ ] **Step 5: Contrôleur Stimulus.** `toggleChamp(event)` : POST, remet la case dans son état précédent et appelle
  `callOut` en cas d'échec. `this.dispatch('saved')` après chaque succès, **avant** `reloadPartial()`.
  `reloadPartial()` rouvre les `<details>` qui étaient ouverts.
- [ ] **Step 6: Relancer, puis `npm run lint`.** Attendu : OK.
- [ ] **Step 7: Commit** `feat(plaquette): choisir les champs affichés dans chaque rubrique`

### Task 4: Aperçu à côté des réglages

**Files:**
- Modify: `templates/plaquette/index.html.twig`
- Modify: `assets/controllers/plaquette-preview_controller.js`
- Modify: `docs/composants/exports-pdf-excel.md`
- Test: `tests/Functional/Controller/PlaquetteAccessTest.php`

**Interfaces — Consumes:** événement `plaquette-rubriques:saved`

- [ ] **Step 1: Ajouter le test** `testApercuDansOngletRubriques` : `#panel-rubriques` contient
  `iframe[data-plaquette-preview-target="iframe"]` ; `#tab-apercu` et `#panel-apercu` n'existent plus.
- [ ] **Step 2: Lancer.** Attendu : échec.
- [ ] **Step 3: Vue.** Déplacer le bloc aperçu dans `#panel-rubriques`, en grille deux colonnes à partir de `xl`,
  empilée en dessous. L'élément `plaquette-preview` englobe les réglages et porte
  `data-action="plaquette-rubriques:saved->plaquette-preview#refreshLater"`.
- [ ] **Step 4: Stimulus.** `refreshLater()` : `clearTimeout` puis `updatePreview()` après 800 ms ; `disconnect()`
  annule le délai. Ajouter `?t=<Date.now()>` à l'URL de l'iframe pour forcer le rechargement.
- [ ] **Step 5: Documentation.** Dans `docs/composants/exports-pdf-excel.md`, décrire `champsMasques`,
  `CHAMPS_PLAQUETTE` et la règle des champs vides.
- [ ] **Step 6: Vérifier.** Suite PHPUnit, PHPStan, `npm run lint`, `npm run build`. Attendu : aucun échec ni erreur
  nouveaux.
- [ ] **Step 7: Vérifier dans le navigateur** (`http://localhost:8821/communication/plaquette`) : masquer un champ,
  cliquer vite plusieurs cases, réordonner, réinitialiser, télécharger le PDF et le comparer à l'aperçu.
- [ ] **Step 8: Commit** `feat(plaquette): aperçu à côté des réglages`
