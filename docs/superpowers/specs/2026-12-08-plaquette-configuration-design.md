# Plaquette de formation : choix des informations et aperçu

Date : 2026-12-08. Statut : à valider.

## Pourquoi

Les composantes impriment les plaquettes et les distribuent aux étudiants et à d'autres publics, pour expliquer les
formations et les parcours. Chaque composante doit choisir ce qu'elle montre et voir le résultat avant d'imprimer.

## Objectifs

- Afficher ou masquer chaque information à l'intérieur d'une rubrique, en plus des rubriques entières.
- Voir l'aperçu du PDF à côté des réglages, mis à jour après chaque changement.
- Produire un document distribuable : aucune mention « Erreur » ni libellé sans contenu.
- Afficher les rubriques formation, y compris quand la formation a des parcours.

## Hors périmètre

- Mode résumé (reporté).
- Réglage par formation ou par parcours : le réglage reste au niveau de la composante.
- Couleur par composante, image de fond, autre format que l'A4 portrait.
- Éditeur de blocs libre.

## Ce qui serait un échec

- Un aperçu différent du PDF imprimé.
- Une information qui disparaît chez une composante qui n'a touché à aucun réglage.

## Approches étudiées

| Approche | Avantage | Inconvénient | Décision |
|---|---|---|---|
| A. Étendre le réglage JSON existant, aperçu avec le vrai PDF | fidèle à l'impression, sans migration | chaque mise à jour attend une génération PDF | **retenue** |
| B. Aperçu HTML instantané, PDF à l'export | réactif | sauts de page différents du PDF | écartée |
| C. Éditeur de blocs | très souple | gros chantier, entretien lourd | écartée |

## Contraintes

- Partir de `fix/plaquette-droits-acces` : consultation avec `SHOW`, modification avec `EDIT` et jeton CSRF.
- Ne pas changer le style de `templates/pdf/formation_plaquette.html.twig` (règle de
  `docs/composants/exports-pdf-excel.md`). Seules les conditions d'affichage changent.
  Exception décidée le 2026-12-08 : correction du remplissage des deux colonnes et des titres isolés.
- Préserver les `data-*`, contrôleurs et cibles Stimulus existants.

## Conception

Les points ci-dessous sont des propositions à valider avec le reste du document.

### Réglage des champs

`Composante::plaquette_rubriques` contient aujourd'hui `formation` et `parcours` (rubrique vers position, `null` si
masquée). Ajouter `champsMasques` : rubrique vers liste des champs masqués. Enregistrer les champs **masqués** garde
tout visible par défaut, y compris les champs ajoutés plus tard.

| Rubrique | Champs réglables |
|---|---|
| `identiteFormation` | accréditation, composante porteuse, RNCP, responsable, email |
| `localisationFormation` | localisation, régimes, alternance, composantes d'inscription |
| `presentationFormation` | contenu, résultats attendus, rythme, précisions sur le rythme, objectifs |
| `presentationParcours` | organisation, objectifs, résultats attendus |
| `descriptifParcours` | modalités d'enseignement, stages, projets, mémoire, situation professionnelle |
| `localisationParcours` | localisation, régimes, alternance, inscription |
| `inscription` | localisation, régimes, alternance, composantes d'inscription |
| `etApres` | poursuites d'études, débouchés |
| `contacts` | responsables, emails, secrétariat, autres contacts |
| `competences`, `structure`, `admission` | aucun : rubrique entière seulement |

La liste des champs vit dans `Composante`, à côté de `RUBRIQUES_FORMATION` et `RUBRIQUES_PARCOURS`. La route
`app_plaquette_rubriques_reorder` reçoit une action de plus pour afficher ou masquer un champ, et refuse un champ
inconnu. La réinitialisation d'une section réaffiche aussi ses champs.

### Écran

L'onglet « Aperçu en direct » disparaît. L'onglet « Rubriques » affiche les réglages à gauche et l'aperçu à droite,
avec le choix de la formation et le bouton de téléchargement. Sur écran étroit, l'aperçu passe sous les réglages.
Chaque rubrique se déplie pour montrer ses champs. Après un enregistrement réussi, l'aperçu se régénère avec un délai
court, pour regrouper les clics rapprochés. L'indicateur de chargement existant reste visible pendant la génération.
Un utilisateur sans droit `EDIT` voit l'aperçu et les réglages en lecture seule.

### Contenu du PDF

- Un champ vide (y compris un texte riche sans contenu visible) n'affiche ni libellé ni valeur de remplacement.
- Une rubrique sans aucun champ à afficher n'affiche pas son titre.
- Formation avec parcours : les rubriques formation s'impriment **une fois**, avant le premier parcours.
- Formation sans parcours : affichage actuel conservé.

Ce troisième point change la plaquette des formations à parcours, même sans réglage : des rubriques apparaissent.

## Tests

- Unitaires : lecture et écriture de `champsMasques`, ancien format toujours lu.
- Fonctionnels : action d'affichage d'un champ (droits, CSRF, champ inconnu).
- Rendu Twig : champ masqué absent, champ vide sans « Erreur », rubriques formation présentes une seule fois.
- Navigateur : réglages, régénération de l'aperçu, PDF téléchargé.

## Documentation

Mettre à jour `docs/composants/exports-pdf-excel.md` et la tâche 19 de `docs/SUIVI_TODOS.md` si elle est tranchée.

## Laissé à la réalisation

Noms des clés de champs, découpage des contrôleurs Stimulus, durée du délai avant régénération.

## Ajout : couleur principale

Demande ajoutée après la première version. Approches : une couleur principale (retenue), deux couleurs
(principale et accent, risque d'associations illisibles), palette imposée (pas de couleur exacte de composante).

- Onglet « Charte graphique » : sélecteur, enregistrement, retour au bordeaux `#660800`.
- Couleur refusée sous un contraste de 4,5 avec le blanc ; seul le format `#rrggbb` est accepté.
- Clé `couleur` de `Composante::plaquette_rubriques`, sans migration. Mêmes droits et CSRF que la page.
- Les images (bannière, vague de pied de page, logo) gardent leurs couleurs.

## Ajout : coordonnées en pied de page

- Onglet « Charte graphique » : deux cases (adresse, mail de contact de la composante), cochées par défaut.
- Affichage en bas à gauche de chaque page ; une information non renseignée est ignorée.
- Clé `pied` de `Composante::plaquette_rubriques`, sans migration. Mêmes droits et CSRF que la page.
