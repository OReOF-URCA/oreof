# Formulaires JSON configurables : `JsonConfigType` + `DynamicFieldsType`

Quand lire : champ de configuration JSON, champs spécifiques par plateforme d'admission, ou nouveau type de formulaire
personnalisé.
À mettre à jour si : `src/Form/Type/{JsonConfigType,DynamicFieldsType,InlineCreateEntitySelectType}.php`, `JsonToKeyValueTransformer`, widget `json_config_widget`, contrôleurs `{json-config,inline_create}_controller.js`, formulaires `PlateformeAdmission*Type`.

## Flux

1. **Définition** — `PlateformeAdmissionType` : `configuration` et `definitionChamps` en `JsonConfigType` →
   stocké dans `PlateformeAdmission::definitionChamps` (JSON).
2. **Génération** — `PlateformeAdmissionParametreType` : sur `FormEvents::PRE_SET_DATA`, ajoute `donneesSpecifiques`
   en `DynamicFieldsType` avec `field_definitions` = `$plateforme->getDefinitionChamps()`.
3. **Saisie** — valeurs stockées dans `PlateformeAdmissionParametre::donneesSpecifiques` (JSON, non typé en base ;
   validation uniquement côté formulaire). Lecture : `getDonneesSpecifiques()['cle'] ?? null`,
   Twig `parametre.donneesSpecifiques.cle`.

Ajouter un champ = modifier la définition JSON, sans migration ni déploiement. Structure complexe/imbriquée → créer un
FormType dédié plutôt que ce mécanisme.

## Fichiers

| Rôle | Fichier |
|---|---|
| Type JSON (parent `TextareaType`, prefix `json_config`) | `src/Form/Type/JsonConfigType.php` |
| Transformer tableau PHP ↔ chaîne JSON | `src/Form/DataTransformer/JsonToKeyValueTransformer.php` |
| Génération de champs | `src/Form/Type/DynamicFieldsType.php` |
| Widget (onglets Assistant / JSON) | bloc `json_config_widget` : `templates/communs/form_theme_v2.html.twig`, `templates/communs/form/_json_config_widget.html.twig` |
| Stimulus | `assets/controllers/json-config_controller.js` |

## `JsonConfigType`

Options : `add_button_text` (« Ajouter une configuration »), `help_text` (null), `required` (false). Deux modes
synchronisés : Assistant (lignes clé/type/valeur, types texte/nombre/booléen/tableau/objet ; type inconnu → texte) et
JSON brut (validation au blur, formatage). JSON vide → `[]` ; JSON invalide → exception du transformer. Initialiser
avec `[]` plutôt que `null` ; si la structure doit respecter un schéma, ajouter un `#[Assert\Callback]` sur l'entité.

Actions Stimulus : `switchToWizard`, `loadWizardFromJson`, `addWizardRow`, `removeWizardRow`, `updateJsonFromWizard`,
`onTypeChange`, `switchToJson`, `validate`, `format`, `clear`.

## `DynamicFieldsType` — schéma de définition

```json
{ "nom_du_champ": { "type": "text", "label": "…", "required": false, "help": "…", "placeholder": "…",
  "min": 0, "max": 100, "max_length": 255, "choices": {"Libellé": "valeur"}, "multiple": false,
  "expanded": false, "default": null, "attr": {} } }
```

| `type` | Type Symfony | Validation générée |
|---|---|---|
| `text`, `textarea` | Text/TextareaType | `Length(max_length)` + `maxlength` |
| `email` | EmailType | `Email` |
| `url` | UrlType | `Url` |
| `integer`, `number` | IntegerType | `GreaterThanOrEqual(min)`, `LessThanOrEqual(max)` + attrs |
| `float`, `decimal` | NumberType | idem |
| `checkbox`, `boolean` | CheckboxType | — |
| `date` | DateType | — |
| `choice`, `select` | ChoiceType | `choices`, `multiple`, `expanded` |
| autre | TextType | — |

`required: true` → `NotBlank`. `default` → option `data`. Non supporté : validation inter-champs, champs conditionnels.

Clés : explicites en snake_case (`url_inscription`, pas `url1`) ; toujours un `help` ; `min`/`max` sur les nombres ;
`required` seulement si réellement obligatoire. Exemples par plateforme : `exemples-plateformes.md`.

## `InlineCreateEntitySelectType`

Sélecteur d'entité avec bouton permettant de basculer en mode création à la volée (*inline create*).

| Rôle                                      | Fichier                                                                                                                   |
|-------------------------------------------|---------------------------------------------------------------------------------------------------------------------------|
| Type (`inline_create_entity_select`)      | `src/Form/Type/InlineCreateEntitySelectType.php`                                                                          |
| Création / domaine / déduction nom-prénom | `src/Service/User/InlineUserCreator.php`                                                                                  |
| Endpoint AJAX (formulaires en autosave)   | `src/Controller/UserInlineCreateController.php` (`app_user_inline_create`)                                                |
| Template email identifiants externes      | `templates/mails/user/acces_ajoute_externe.html.twig`                                                                     |
| Thème de rendu (row & label)              | `templates/communs/form_theme_v2.html.twig` (`inline_create_entity_select_row`, `form_label_inline_create_entity_select`) |
| Contrôleur Stimulus                       | `assets/controllers/inline_create_controller.js`                                                                          |

Options principales :
- `class` (requis) : FQCN de l'entité (ex. `User::class`).
- `autocomplete` (défaut `true`) : active Symfony UX Autocomplete (`true` ou nom de classe `AutocompleteField`).
- `create` : callable pour instancier et configurer l'entité si création demandée (peut retourner `null` — ex. `User`
  absent du LDAP ou champs externes manquants — auquel cas aucune entité incomplète n'est persistée et la validation
  remonte les erreurs sur les sous-champs).
- `find_existing` : callable pour éviter les doublons lors de la saisie (vérifie `email` et `username` pour `User`).
- `ldap_check` : valide l'existence dans le LDAP si `User` et que le domaine email correspond à celui de
  l'établissement.
- `new_placeholder` : texte placeholder pour le champ de création.

### Gestion du domaine établissement et des comptes externes (`User`)

- Le domaine email de l'établissement est configuré sur `Etablissement` (`EtablissementType::domaine`, stocké dans
  `options['domaine']`, défaut `Etablissement::DEFAULT_DOMAINE = '@univ-reims.fr'`).
- Si l'adresse saisie correspond au domaine de l'établissement, le compte est vérifié via LDAP (`LdapEmailExists` avec
  `skipExternalDomain: true` + `AddUser::addUser()`).
- Si l'adresse appartient à un domaine externe :
    - un bandeau d'avertissement signale l'absence de vérification LDAP et propose la création d'un compte local
      (`username` = adresse email) ;
    - les sous-champs `prenom` et `nom` s'affichent et sont pré-remplis automatiquement à partir de l'adresse email
      (sauf saisie manuelle) ;
    - une case à cocher optionnelle `sendAccessEmail` permet de générer un mot de passe temporaire et d'envoyer les
      identifiants via `mails/user/acces_ajoute_externe.html.twig`.
- Dans un formulaire en `autosave` (`ParcoursStep1Type`), le contrôleur Stimulus `inline-create` bloque la propagation
  `change` des sous-champs de création et affiche un bouton « Créer et sélectionner ce compte » appelant
  `app_user_inline_create`, puis sélectionne l'utilisateur créé dans le champ `entity` pour déclencher la sauvegarde
  automatique.

