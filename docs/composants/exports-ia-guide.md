# Guide IA — Exports PDF & Excel ORéOF

Quand lire : toute tâche IA créant ou modifiant un export PDF ou Excel, un template dans `templates/pdf/` ou
`templates/excel/`, ou un service d'export.
À mettre à jour si : les règles de profils (`standard` / `officiel` / `plaquette`), les services
`OreofSpreadsheetRenderer`, `ExportBranding`, `MyGotenbergPdf`, `ExcelWriter` ou les attributs `data-xls-*` autorisés
changent.

## Arbre de décision rapide

1. **Identifier la nature du document** (`official: true` est **le défaut** sur tous les moteurs et fallbacks Twig, par
   sécurité) :
    - **Document officiel** (MCCC `Annexe_MCCC*`, Annexes CA / Offre `OffreAnnexesExportService`, PV / arrêtés
      institutionnels, synthèses d'offre pour instances) → profil `official: true` (défaut).
    - **Plaquette de formation** (`formation_plaquette.html.twig`) → profil `withTemplate: true` (charte composante
      prioritaire à 100 %).
    - **Export de travail / pilotage** (`src/Classes/Export/` hors `ExportMccc`, `PilotageParcoursExcelExporter`,
      exports d'extraction, listes internes) → passer **explicitement** `official: false` / `'official' => false` pour
      activer le profil **standard ORéOF** (double logo + onglet `À propos`).
2. **Choisir le moteur** :
    - **PDF** → `App\Classes\MyGotenbergPdf`.
    - **Excel depuis un template HTML Twig** → `App\Service\Export\OreofSpreadsheetRenderer` (jamais
      `SpreadsheetRenderer` brut sur un nouvel export).
    - **Excel impératif / modèle `.xlsx` existant** → `App\Classes\Excel\ExcelWriter`.

## Règles impératives (à respecter sans exception)

- **Ordre et source des logos** : toujours le **logo établissement en premier** (résolu via `ExportBranding` depuis
  `Etablissement`, avec fallback `logo_urca.png`), puis un éventuel logo de composante (PDF), puis le **logo ORéOF** en
  dernier. Ne jamais coder en dur le nom ou le sigle d'établissement : utiliser les helpers
  `ExportBranding::getInstitutionName()` / `getInstitutionShort()` ou les variables `xls_branding` / `institutionName` /
  `institutionShort`.
- **Documents officiels (`official: true`, défaut)** :
    - **Uniquement le logo établissement**. Jamais de logo ORéOF, jamais de mention ORéOF dans le bandeau, jamais
      d'onglet `À propos` dans Excel.
    - Préserver les pieds de page personnalisés existants des modèles MCCC (mentions CFVU).
- **Exports Excel non officiels (`official: false` explicite)** :
    - Passer explicitement `'official' => false` (Twig/PDF) ou `official: false` (`ExcelWriter`).
    - Sous `OreofSpreadsheetRenderer`, inclure le partiel `templates/excel/_partials/_bandeau.html.twig` en tête du
      tableau principal (`bannerBottomRow: 2`). Sous `ExcelWriter`, `ExportBranding::prependSheetBanner()` insère
      automatiquement ce même bandeau 3 lignes sur les feuilles de données (désactivable via `withBanner: false`).
    - L'onglet `À propos` doit être présent en fin de classeur (généré automatiquement par `OreofSpreadsheetRenderer` et
      `ExcelWriter`, avec retour sur l'onglet actif `0` en `A1`).
    - L'onglet `À propos` et le bandeau nécessitent `nb_cols >= 3` pour afficher les deux logos côte à côte ; en
      dessous, le partiel bascule automatiquement en mode compact sans collision.
- **Plaquettes PDF (`withTemplate: true`)** :
    - Ne jamais modifier les couleurs, polices ou gabarits composante (`formation_plaquette.html.twig`, `#660800`). La
      seule signature ORéOF autorisée est la mention discrète déjà gérée dans `templates/pdf/footer.html.twig`.

## Pièges techniques à éviter

- **`strict_variables: true` en env `test`** : toutes les variables optionnelles des partiels Twig PDF/Excel doivent
  utiliser `is defined`, `??` ou `|default(...)`. **Attention aux booléens à défaut `true`** : en Twig,
  `false|default(true)` renvoie `true` (car `false` est considéré « vide ») — toujours utiliser `official ?? true` (et
  jamais `official|default(true)`).
- **`CampagneCollecte` est un objet sans `__toString()`** : ne jamais faire `{{ campagne }}` directement dans un
  template partagé ; utiliser `xls_branding.campagne` ou `campagne.libelle`.
- **`HtmlTableInterpreter` (`data-xls-*`)** :
    - Ne **jamais** passer `data-xls-img-width` avec `data-xls-img-height` : ne fixer que `data-xls-img-height` pour
      conserver le ratio d'aspect des logos.
    - Les attributs autorisés sont validés par `AttributeValidator` : vérifier la liste avant d'en inventer un nouveau.
    - `data-xls-bg-color` ne colore que la cellule en haut à gauche d'un `colspan` ; le fond complet `#F8FAFC` et la
      bordure basse du bandeau sont appliqués par `OreofSpreadsheetRenderer` via l'option `bannerBottomRow`.
- **Gotenberg header/footer** :
    - Utiliser uniquement des `data:` URI (fournis par `ExportBranding`) et éviter toute balise `<footer>` imbriquée
      dans `templates/pdf/footer.html.twig`.
    - Dans les templates de contenu PDF standards (`templates/pdf/`), réutiliser `pdf/base-pdf.html.twig` et
      `{% include 'pdf/_partials/_doc_banner.html.twig' %}` plutôt que dupliquer des styles inline.

## Checklist avant de terminer une tâche d'export

1. Le profil (`officiel` par défaut, `standard` avec `official: false` explicite, ou `plaquette`) correspond-il au
   document ?
2. Si Excel non officiel : `official: false` passé explicitement, bandeau présent, `bannerBottomRow` passé, `freeze` /
   `autofilter` décalés, onglet `À propos` présent et onglet `0` actif ?
3. Si Excel/PDF officiel : zéro logo ORéOF, zéro onglet `À propos`, zéro mention ORéOF dans le bandeau ?
4. Template testé sous Twig avec `strict_variables => true` + PHPStan + PHPUnit verts ?
