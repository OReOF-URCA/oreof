# Commandes console `app:*`

Quand lire : exécuter ou modifier une commande. Source de vérité : `src/Command/` (`php bin/console list app` dans le
conteneur, `--help` pour les options). Exécution : `make cli APP=v2` puis `php bin/console <commande>`.
À mettre à jour si : `src/Command/` (commande ajoutée/renommée/supprimée, option modifiée).

## Migration / structure de données

| Commande | Rôle | Options |
|---|---|---|
| `app:migrate:v2` | migration additive main → V2 (dry-run par défaut) | `--apply`, `--check`, `--step=`, `--force` — voir `docs/architecture/migration-v2.md` |
| `app:migrate:v2:cleanup` | suppressions destructives post-validation V2 | `--apply --confirm-backup` |
| `app:transfer-mentions` | migration des mentions vers les périodes d'accréditation et report de `classique` sur les formations | `--apply` (dry-run par défaut) |
| `app:semestre:migrate-tronc-commun` | semestres tronc commun → semestres mutualisés (campagne courante) | `--apply`, `--campaign`, `--formation`, `--porteur`, `--mapping-file`, `--allow-cross-formation`, `--output` |
| `app:parcours-copy-data` | recopie heures/ECTS/MCCC vers les fiches matières | voir `docs/ops/recopie-fiche-matiere.md` |
| `app:parcours:delete` | suppression définitive d'un parcours (erreurs de création/recopie) avec analyse préalable d'impact | `id`, `--force`, `--dry-run` |
| `app:formation:delete` | suppression définitive d'une formation (si pas de parcours ou parcours par défaut) avec analyse préalable d'impact | `id`, `--force`, `--dry-run` |

## Campagnes / années

| Commande | Rôle | Options |
|---|---|---|
| `app:duplicate-for-new-annee` | duplique une campagne de collecte pour l'année suivante | `--annee-source=<PK campagne>` |
| `app:new-annee-universitaire` | duplique parcours et formations (ancien mécanisme) | `--generate-full-database` |
| `app:create-annee` | création et rattachement des années manquantes aux semestres | `--campagne=`, `--type-diplome=`, `--parcours=`, `--dry-run` |
| `app:compare-parcours-n1` | compare la maquette, fiches matières, mutualisations et volumes N-1 => N pour détecter les régressions (ex. sync ORéBUT) | `--parcours=`, `--formation=`, `--campagne=`, `--type-diplome=`, `--scope=parcours\|formation`, `--all-fiches`, `--only-diff`, `--detail`, `--json` |
| `app:restore-parcours-from-n1` | restaure et réaligne le contenu d'un parcours N depuis sa source N-1 (`parcoursOrigineCopie` / `ficheMatiereOrigineCopie`) | `--campagne=`, `--formation=`, `--parcours=`, `--type-diplome=`, `--clean-orphans`, `--dry-run` |
| `app:update-timeline` | recopie les données des campagnes dans `timeline` | — |

## Calculs / mises à jour en masse

| Commande                                   | Rôle                                                                                                             | Options                                                                                                               |
|--------------------------------------------|------------------------------------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------------|
| `app:calcul-volume-horaire`                | calcule et stocke les volumes horaires de tous les parcours                                                      | argument `campagne`, `--all`, `--historique`                                                                          |
| `app:formation:check-completion`           | vérifie/met à jour la complétion des onglets de formation (`formation_tab_state`)                                | `--formation`, `--parcours`, `--fichematiere`, `--all`, `--dry-run`, `--save`, `--format`, `--output`                 |
| `app:parcours:check-completion`            | vérifie/met à jour la complétion des onglets de parcours (`parcours_tab_state`) et optionnellement des semestres | `--parcours`, `--formation`, `--campagne`, `--all`, `--with-semestres`, `--dry-run`, `--save`, `--format`, `--output` |
| `app:fiche-matiere:check-completion`       | vérifie/met à jour la complétion des onglets de fiche matière (`fiche_matiere_tab_state`) d'une campagne         | `--campagne`, `--fiche-matiere`, `--parcours`, `--formation`, `--all`, `--dry-run`, `--save`, `--format`, `--output`  |
| `app:update-pourcentage`                   | champ pourcentage des `FicheMatiere`                                                                             | —                                                                                                                     |
| `app:update-codification`                  | génère la codification des formations                                                                            | —                                                                                                                     |
| `app:update-code-bcc`, `app:update-ac`     | codes BCC / apprentissages critiques                                                                             | —                                                                                                                     |
| `app:update-dpe`, `app:update-slug`        | DPE / slugs                                                                                                      | —                                                                                                                     |
| `app:update-droits`                        | profils selon les responsabilités                                                                                | —                                                                                                                     |
| `app:update-notif`                         | active les notifications par défaut                                                                              | —                                                                                                                     |
| `app:recopie-profils`                      | recopie les profils utilisateurs d'une campagne vers une autre                                                   | `[annee-depart]`, `[annee-arrivee]`, `--annee-depart=`, `--annee-arrivee=`, `--dry-run`, `--force`                    |
| `app:recopie-domaine`                      | recopie les domaines                                                                                             | —                                                                                                                     |
| `app:translations:import-missing`          | importe les traductions manquantes, reformate `translations/*.yaml`                                              | `--translations-dir`, `--simulate`, `--overwrite`, `--format`, `--no-backup`                                          |
| `app:parcours:fix-coherence-ouverture`     | corrige les incohérences d'ouverture parcours / années (dry-run par défaut)                                      | `--campagne=2027-2028`, `--apply`, `--action=all\|fermer-annees\|fermer-parcours`                                     |
| `app:coherence:analyze`                    | analyse la cohérence rédactionnelle et structurelle des parcours (règles + IA optionnelle)                       | `--campagne=`, `--parcours=`, `--limit=`, `--no-ai`, `--force`                                                        |
| `app:workflow:check-metadata-completeness` | contrôle les metadata des workflows                                                                              | —                                                                                                                     |

## Publication / exports / versioning

| Commande                                                  | Rôle                                                                                 | Options                                                                                                                                                               |
|-----------------------------------------------------------|--------------------------------------------------------------------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `app:mccc-pdf`                                            | PDF des MCCC                                                                         | `--generate-parcours=<id>`, `--generate-all-parcours` (`valide_cfvu`, `valide_ses` ou `isMaquettesPubliees()`), `--generate-today-cfvu-valid` (`valide_cfvu` du jour) |
| `app:genere-synthese`                                     | PDF de synthèse des parcours soumis au central                                       | —                                                                                                                                                                     |
| `app:publish-valid-parcours`                              | publie automatiquement les parcours programmés (`dpeParcoursPublication`)            | `--date-is-today` (applique `publier_offre`, `republier_offre`, `publier_maquettes` échus), `--export-missing=not-valid\|no-cfvu-date\|no-conseil-date`               |
| `app:versioning-parcours`, `app:versioning-fiche-matiere` | sauvegarde (versioning) parcours / fiches de la DPE courante                         | `--dpe-full-valid-database --with-campagne-id=<id>`, `--dpe-today-cfvu-valid`, `--with-skip-option`, `--single-parcours=<id>`                                         |
| `app:api-json-versioning`                                 | API JSON du versioning                                                               | `--generate-index-api`, `--version-two`                                                                                                                               |
| `app:export-v2:seed-modeles`                              | initialise en base les modèles d'export V2 par défaut manquants (`export_v2_modele`) | —                                                                                                                                                                     |
| `app:export-elp-apogee`                                   | ELP/LSE vers Apogée (Excel, JSON, WS)                                                | ci-dessous                                                                                                                                                            |

### `app:export-elp-apogee`

`--mode=test|production` (défaut `test`). Exports : `--full-excel-export=Semestre|UE|EC`, `--parcours-excel-export=<id>`
(`--with-filter`), `--parcours-lse-excel-export`, `--full-lse-excel-export`, `--with-json-export`. Insertions (APOTEST
puis prod via WS) : `--dummy-insertion`, `--dummy-lse-insertion`, `--parcours-insertion`, `--full-parcours-insertion`,
`--full-lse-insertion`, `--dump-parcours-to-insert`, `--with-exclusion`, `--format-formation-to-exclude`. Contrôles :
`--check-duplicates`, `--check-duplicates-with-apogee`, `--check-duplicates-from-json-export`, `--check-lse-test-json`,
`--check-nested-children`, `--full-verify-data`, `--report-invalid-data`, `--report-invalid-apogee-code`,
`--check-diff`.

## Compteurs des clés API

Planifier chaque heure `php bin/console app:cles:purger` pour supprimer les compteurs de plus de 24 h. Voir [Clés API](../composants/cles-api.md).
