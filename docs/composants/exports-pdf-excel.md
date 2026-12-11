# Exports PDF & Excel — Signature et charte ORéOF

Quand lire : créer ou modifier un export PDF (`MyGotenbergPdf`) ou Excel (`OreofSpreadsheetRenderer`, `ExcelWriter`), un
bandeau, un en-tête/pied de page ou la feuille `À propos`.
À mettre à jour si : `src/Service/Export/ExportBranding.php`, `src/Service/Export/OreofSpreadsheetRenderer.php`,
`src/Classes/MyGotenbergPdf.php`, `src/Classes/Excel/ExcelWriter.php`, `src/Entity/Etablissement.php`
(`options['sigle'|'logo'|'couleurPrimaire'|'couleurAccent']`), `src/Form/EtablissementBrandingType.php`,
`templates/pdf/header.html.twig`, `templates/pdf/footer.html.twig`, `templates/pdf/base-pdf.html.twig`,
`templates/pdf/_partials/_doc_banner.html.twig`, `templates/excel/_partials/_bandeau.html.twig`,
`templates/offre_v2/export/_header_annexe.html.twig`, logos dans `public/images/`,
`src/Controller/ExportV2Controller.php`, `src/Entity/ExportV2Modele.php`, `src/Repository/ExportV2ModeleRepository.php`,
`src/Command/ExportV2SeedModelesCommand.php`, `src/Service/ExportV2/**`, `templates/export_v2/*.html.twig`,
`assets/controllers/export_v2*.js`.

## Architecture

| Brique                 | Chemin                                                                                                                                              | Rôle                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
|------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Charte & utilitaires   | `src/Service/Export/ExportBranding.php`                                                                                                             | Palette principale / UI dérivée / accent / Slate (configurable via `Etablissement`), résolution dynamique de l'établissement (`Etablissement` : `libelle`, `options['sigle']`, `options['logo']`, `options['couleurPrimaire']`, `options['couleurAccent']` avec fallback URCA), chemins & data-URIs des logos, métadonnées classeur, en-têtes/pieds d'impression, bordure d'accent, bandeau `prependSheetBanner()`, génération de l'onglet `À propos`. |
| Moteur Excel Twig      | `src/Service/Export/OreofSpreadsheetRenderer.php`                                                                                                   | Encapsule `SpreadsheetRenderer` (`HtmlToSpreadsheetBundle`). Injecte `xls_branding`, uniformise le fond Slate `#F8FAFC` et la bordure basse du bandeau (`bannerBottomRow`), ajuste les largeurs de colonnes sous les logos (`postProcessDrawings()`), applique métadonnées + impression, ajoute l'onglet `À propos` (sauf `official: true` ou `withAboutSheet: false`), remet l'onglet actif à `0` (`A1`).                                             |
| Moteur Excel impératif | `src/Classes/Excel/ExcelWriter.php`                                                                                                                 | Exports historiques et modèles `.xlsx` (`public/modeles/`). Détecte `Annexe_MCCC*` via `$officialTemplate`, préserve les footers personnalisés (CFVU), insère le bandeau 3 lignes (`prependSheetBanner()`), applique métadonnées + impression et ajoute `À propos` sur les exports non officiels (`genereFichier()`, `saveFichier()`).                                                                                                                 |
| Moteur PDF Gotenberg   | `src/Classes/MyGotenbergPdf.php`                                                                                                                    | Injecte `oreofBranding`, `logoUrcaUri`, `logoOreofUri`, `logoComposanteUri`, `oreofIconUri`, `institutionName`, `institutionShort`, `kicker`, `final`, `official`, `withTemplate` dans `pdf/header.html.twig`, `pdf/footer.html.twig` et le template de contenu.                                                                                                                                                                                       |
| Partiels & bases       | `templates/pdf/{base-pdf,header,footer}.html.twig`, `templates/pdf/_partials/_doc_banner.html.twig`, `templates/excel/_partials/_bandeau.html.twig` | Gabarits communs à réutiliser.                                                                                                                                                                                                                                                                                                                                                                                                                         |

## Trois profils de rendu

| Profil                                           | Option / Contexte                                                                                                    | Logos & mentions                                                                                                                                                                       | Onglet `À propos` (Excel)                                                                 | Couleur d'accent                                     |
|--------------------------------------------------|----------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|-------------------------------------------------------------------------------------------|------------------------------------------------------|
| **Officiel** (défaut — MCCC, Annexes CA / Offre) | `official: true` **(défaut)** ou modèle `Annexe_MCCC*`                                                               | **Logo établissement uniquement**, aucune mention ni logo ORéOF                                                                                                                        | **Non** (jamais ajouté)                                                                   | Couleur principale uniquement (`#1E1B4B` par défaut) |
| **Standard ORéOF** (travail / pilotage)          | `official: false`, `withTemplate: false` (`src/Classes/Export/` hors `ExportMccc`, `PilotageParcoursExcelExporter`…) | **Logo établissement en premier**, puis logo composante éventuel (PDF), puis **logo ORéOF** (`Logo_texte_fond_clair.svg` en PDF, `Logo_min.png` en Excel)                              | **Oui** (obligatoire, tab couleur d'accent `#CC6600` par défaut, orientation Portrait A4) | Principale + Accent                                  |
| **Plaquette** (PDF uniquement)                   | `withTemplate: true`                                                                                                 | Charte composante/établissement prioritaire à 100 % (`headerPlaquette` / `footerPlaquette` ou fallback sans logo ORéOF) + mention discrète `Édité via ORéOF • <Sigle>` en pied de page | —                                                                                         | Charte composante (`#660800` / personnalisée)        |

## Logos & identité établissement

- Identité établissement résolue dynamiquement depuis l'entité `App\Entity\Etablissement` (table `etablissement`) et
  éditable depuis le CRUD Établissement via l'entrée de liste **« Identité & Exports »** (`app_etablissement_branding`,
  formulaire `EtablissementBrandingType`, contrôleur Stimulus `color-picker`) :
    - Nom complet : `Etablissement::getLibelle()` (fallback : `Université de Reims Champagne-Ardenne`).
    - Sigle / nom court : `Etablissement::getSigle()` stocké dans `options['sigle']` (fallback : `URCA` si le libellé
      vaut URCA ou est vide, sinon `libelle`).
    - Logo (toujours en 1re position) : `Etablissement::getLogo()` stocké dans `options['logo']` et téléversé via
      `EtablissementType` / `EtablissementBrandingType` (`SecureUploadService` contexte `logos` →
      `public/uploads/logos/`, PNG/JPG) ; fallback sur `public/images/logo_urca.png` (`600×367`, PNG).
    - Couleurs `#RRGGBB` (colorpicker + code hexadécimal) : `options['couleurPrimaire']` (fallback `#1E1B4B`) et
      `options['couleurAccent']` (fallback `#CC6600`). La variante `primaryUi` (`--oreof-primary-ui`) est dérivée
      automatiquement de `couleurPrimaire` (`ExportBranding::getPrimaryUiColor()`, avec `#4F46E5` par défaut pour
      l'indigo `#1E1B4B`). Ces couleurs sont propagées dans les PDF (`--oreof-primary`, `--oreof-primary-ui`,
      `--oreof-accent`, `header.html.twig`, `footer.html.twig`) et Excel (`_bandeau.html.twig`,
      `OreofSpreadsheetRenderer`, `ExcelWriter`, onglet `À propos`).
- ORéOF PDF (en-tête) : `public/images/Logo/Logo_texte_fond_clair.svg` ; PDF (icône pied de page) :
  `public/images/Logo/Logo.svg`.
- ORéOF Excel (bandeau & onglet `À propos`) : `public/images/Logo/Logo_min.png` (`215×66`, PNG — PhpSpreadsheet requiert
  un format bitmap).

## Usage Excel (`OreofSpreadsheetRenderer`)

```php
return $this->spreadsheetRenderer->renderFromTemplate(
    'admin/mon_export_excel.html.twig',
    $context,
    'mon-export.xlsx',
    [
        'official' => false, // requis pour un export de travail/pilotage ; défaut = true
        'title' => 'Titre du tableau',
        'subtitle' => 'Périmètre',
        'campagne' => $campagne, // string ou objet avec getLibelle()
        'bannerBottomRow' => 2, // lignes 1-2 du partiel _bandeau.html.twig
    ],
);
```

Dans le template Twig Excel (`<thead>` avant la ligne d'en-tête de colonnes) :

```twig
{% include 'excel/_partials/_bandeau.html.twig' with {nb_cols: 6} %}
```

- Adapter `data-xls-freeze` et `data-xls-autofilter` au décalage de 3 lignes du bandeau (lignes 1–2 bandeau, ligne 3
  espaceur, ligne 4 en-têtes → `data-xls-freeze="A5"`, `data-xls-autofilter="A4:F4"`).
- Les en-têtes de colonnes standards utilisent `data-xls-bg-color="#1E1B4B"` et `data-xls-font-color="#FFFFFF"`.
- Les templates d'annexes officielles (`templates/offre_v2/export/plateforme_*.html.twig`) conservent `#1B365D` (lié au
  CSS de prévisualisation web `preview.html.twig`) et incluent `offre_v2/export/_header_annexe.html.twig` qui délègue au
  bandeau en mode `official: true` (défaut) tout en restant masqué si `is_web_preview` est vrai.

## Usage Excel (`ExcelWriter`)

- `nouveauFichier()` réinitialise `$officialTemplate = false`.
- `createFromTemplate($fichier)` active automatiquement `$officialTemplate = true` lorsque `$fichier` contient
  `Annexe_MCCC`.
- `genereFichier($name, $grid = false, $official = true, $withAboutSheet = true, $withBanner = true)` et
  `saveFichier($name, $dir, $official = true, $withAboutSheet = true, $withBanner = true)` :
  - lorsque `!$official && !$officialTemplate && $withBanner`, insèrent le bandeau 3 lignes
    (`ExportBranding::prependSheetBanner()`, décalant le contenu existant de 3 lignes tout en préservant
    largeurs/hauteurs
    des modèles comme `export_carif.xlsx`) sur chaque feuille de données ;
  - appliquent `pageSetup()` (métadonnées + en-têtes/pieds d'impression en préservant tout pied de page CFVU existant) ;
  - ajoutent l'onglet `À propos` uniquement si `!$official && !$officialTemplate && $withAboutSheet`, puis réactivent
    l'onglet `0` (`A1`).
- Les exports non officiels dans `src/Classes/Export/` (hors `ExportMccc`) passent explicitement `official: false`.

## Usage PDF (`MyGotenbergPdf`)

Options reconnues dans `$options` :

- `'official' => bool` (défaut `true`) : profil institutionnel URCA sans logo ni mention ORéOF ; passer `false` pour les
  exports de travail/pilotage (ex. `ExportFicheMatiere`, `ExportSyntheseModification`,
  `SyntheseModificationsOffrePdfService`).
- `'withTemplate' => bool` (défaut `false`) : active le gabarit plaquette composante.
- `'campagne' => string|object|null` : alimente le kicker d'en-tête (`ORéOF • Campagne 2027-2028` ou
  `URCA • Campagne ...`).
- `'kicker' => ?string` : surcharge explicite du kicker.
- `'final' => ?bool` : pilote le badge de pied de page (`Document validé` vs `Provisoire non validé`).
- `'attachment' => bool` (défaut `true`) : force le téléchargement (`Content-Disposition: attachment`) ; passer
  `false` pour un affichage `inline` (ex. aperçu iframe dans `PlaquetteController`).

Dans les templates de contenu héritant de `pdf/base-pdf.html.twig`, utiliser les variables CSS (`--oreof-primary`,
`--oreof-accent`, etc.) et le partiel `pdf/_partials/_doc_banner.html.twig` (`kicker`, `title`, `subtitle`, `meta`,
`badge_label`, `badge_tone`). Ne jamais toucher au style composante de `templates/pdf/formation_plaquette.html.twig`.

## Réglages de la plaquette

Réglés par composante sur `/communication/plaquette/{composante}`, enregistrés dans `Composante::plaquette_rubriques` :

- `formation` / `parcours` : position de chaque rubrique, `null` si masquée ;
- `champsMasques` : champs masqués par rubrique (liste dans `Composante::CHAMPS_PLAQUETTE`, libellés
  `champ.<rubrique>.<champ>` du domaine `communication`). Tout champ absent de cette liste est visible ;
- `couleur` : couleur principale du PDF (`#rrggbb`, défaut `Composante::COULEUR_PLAQUETTE_DEFAUT`). Refusée sous
  un contraste de 4,5 avec le blanc. Le gabarit la lit via la variable CSS `--plaquette-couleur` : ne pas réécrire
  de couleur en dur dans `templates/pdf/plaquette/`.
- `pied` : `{adresse, mail}`, affichés par défaut. `Composante::getPlaquetteContacts()` fournit les lignes écrites
  dans `templates/pdf/footer.html.twig` (variable `contacts`), uniquement en mode `withTemplate`.

Règles de rendu : un champ vide (filtre `texte_renseigne`) n'affiche ni libellé ni valeur de remplacement ; une
rubrique sans contenu n'affiche pas son titre ; les rubriques formation d'une formation à parcours s'impriment une
seule fois. Le PDF applique les réglages de la composante **porteuse**.

## Exports configurables V2 (`src/Service/ExportV2/`)

Remplace progressivement les exports tabulaires redondants de `src/Controller/ExportController.php`
(`src/Classes/Export/*`, V1 conservée non dépréciée tant que la V2 est en validation).

- **Routes (`src/Controller/ExportV2Controller.php`)** :
  - `/export/v2` (`app_export_v2_index`, périmètre toutes composantes ou composantes retenues) et
    `/export/v2/composante/{composante}` (`app_export_v2_composante_index`, verrouillé sur une composante) : sélecteur
    compact de modèle + panneau dépliable de colonnes par entité + Card 1 *Périmètre* (composantes, formations,
    parcours) + Card 2 *Filtres complémentaires* + aperçu live avec cases à cocher par ligne (`selectedDpeIds[]`).
  - `/export/v2/constructeur` (`app_export_v2_builder`) et `/export/v2/composante/{composante}/constructeur`
    (`app_export_v2_composante_builder`), plus `POST /export/v2/constructeur/save` et
    `POST /export/v2/modele/{modele}/delete` : constructeur dédié pour assembler et réordonner les colonnes disponibles
    par entité et enregistrer des modèles (`App\Entity\ExportV2Modele`, table `export_v2_modele`) selon 4 niveaux de
    visibilité (`visibilite`) :
      - `etablissement` (`composante = null`) : visible dans toutes les composantes et en vue globale (géré par
        SES/Admin).
      - `admin_ses` (`composante = null`) : réservé aux vues globales `/export/v2*`, masqué dans les vues composante
        (géré par SES/Admin).
      - `composante` (`composante != null`) : rattaché à une composante, visible et éditable dans cette composante (et
        par SES/Admin).
      - `personnel` (`auteur = User`, composante optionnelle) : visible uniquement par son créateur.
        Les permissions globales sont unifiées (**SES = ADMIN** : `ROLE_ADMIN`, `ROLE_SES` ou `SHOW` sur
        `app_etablissement`).
  - `/export/v2/scope-options` (`app_export_v2_scope_options`, JSON formations/parcours filtrés), `/export/v2/preview`
    (Turbo Frame limité à 100 lignes), `/export/v2/download` (`.xlsx` complet ou restreint aux lignes cochées).
- **Modèles par défaut en base (`ExportV2DefaultModeles`, `app:export-v2:seed-modeles`)** : les 9 modèles Parcours
  prédéfinis (`synthese`, `regime`, `responsables`, `semestres_ouverts`, `volume_horaire` en `etablissement` ; `cfvu`,
  `seip`, `carif`, `complet` en `admin_ses`) sont stockés en base (`export_v2_modele`) avec un `code` unique, alimentés
  idempotemment par `ExportV2DefaultModeles::seedMissing()`, la migration `Version20261201183000`,
  `V2DoctrineAlignment`, `FunctionalTestFixtures` et la commande `app:export-v2:seed-modeles`.
- **Socle + catalogue de colonnes par entité (`ExportV2ColumnCatalog`)** : les exports au niveau parcours partagent 6
  colonnes socle (`ExportV2BaseRowBuilder` : `Composante`, `Type de diplôme`, `Mention`, `Parcours`, `Type du parcours`,
  `Lieu`) et sélectionnent des champs individuels groupés par entité (`Formation`, `Parcours`, `DpeParcours`, `User` /
  responsables, `Régimes d'inscription`, `SemestreParcours`, `VolumeHoraireParcours`, `Identifiants techniques`).
- **Datasets détaillés (`ExportV2DetailDatasetInterface`)** : seuls les formats multi-lignes très spécifiques restent en
  PHP, taggés `app.export_v2_detail_dataset` (`CapDetailDataset`, `FiabilisationDetailDataset`, `EcDetailDataset`,
  `FichesMatieresDetailDataset`).
- **Orchestration & rendu** : `ExportV2PresetRegistry` (modèles en base `modele_<id>` ou par `code`, `custom` + datasets
  détaillés) → `ExportV2QueryService` + `ExportV2TableBuilder` (préchargement batch de `ExportV2Context`) →
  `ExportV2ExcelExporter` via `OreofSpreadsheetRenderer` (`official: false`, `bannerBottomRow: 2`, template
  `templates/export_v2/export_excel.html.twig`).

## Vérification

- Tests unitaires associés : `tests/Unit/Service/Export/ExportBrandingTest.php`,
  `tests/Unit/Service/Export/OreofSpreadsheetRendererTest.php`, `tests/Unit/Classes/MyGotenbergPdfTest.php`,
  `tests/Unit/Service/Parcours/PilotageParcoursExcelExporterTest.php`, `tests/Unit/Classes/Excel/ExcelWriterTest.php`,
  `tests/Unit/Service/ExportV2/ExportV2PresetRegistryTest.php`,
  `tests/Unit/Service/ExportV2/ExportV2ExcelExporterTest.php`.
- Tests fonctionnels : `tests/Functional/Controller/ExportV2ControllerTest.php`.
- Toujours tester les templates Twig d'export avec `strict_variables => true` (actif en environnement `test`).
