# Notifications et emails des workflows

Quand lire : modification des destinataires, modèles d'emails, préférences utilisateur ou abonnements aux transitions de
workflow (`dpeParcours`, `dpeParcoursPublication`, `fiche`, `changeRf`, `dpeFormation`).
À mettre à jour si : `src/Workflow/WorkflowNotificationCatalog.php`, `src/Workflow/RecipientResolver.php`,
`src/EventSubscriber/DpeWorkflowSubscriber.php`, `src/Notification/WorkflowNotifier.php`,
`src/Notification/NotificationPreferenceResolver.php`, `src/Notification/NotificationSettingsService.php`,
`src/Controller/Config/NoticationListeController.php`, `src/Controller/ConfigEmailController.php`,
`src/Service/EmailTemplateRenderer.php`, `src/Service/DefaultEmailTemplateLoader.php`, `src/Email/Vars/*`,
`src/Entity/EmailTemplate.php`.

## Architecture unifiée

1. **Catalogue central (`src/Workflow/WorkflowNotificationCatalog.php`)** : référence les 5 workflows (`dpeParcours`,
   `dpeParcoursPublication`, `fiche`, `changeRf` — alias historique `rf`, `dpeFormation`), déduplique les transitions et
   expose les cibles spéciales (`EMAIL_OREOF`, `EMAIL_CENTRAL`, `CHANGE_RF_ANCIEN`, `CHANGE_RF_NOUVEAU`).
2. **Déclenchement unique (`src/EventSubscriber/DpeWorkflowSubscriber.php`)** : écoute `workflow.<nom>.transition` sur
   les 5 workflows, normalise le contexte (`argumentaire -> motif`, `date -> dateCfvu / dateConseil`), transmet
   `fromPlace` et injecte `actor` (utilisateur déclencheur). Ne pas créer de subscriber mail ad hoc par workflow.
3. **Résolution des destinataires (`src/Workflow/RecipientResolver.php`)** :
    - `NotificationListe` (tous les `Profil`, résolus selon `CentreGestionEnum` : `Composante`, `Formation`, `Parcours`,
      `Établissement` ou global ; sans doublon ni crash si relation nulle).
    - `WorkflowRoleNotificationConfig` (`destinataires` + `copies` Cc : jetons spéciaux ou adresses emails directes).
4. **Envoi et surcharge de modèles (`src/Notification/WorkflowNotifier.php`)** :
    - Vérifie si un `EmailTemplate` **actif** (`isActive = true`) en base correspond à `<workflow>_<transition>`
      (fallback `rf_<transition>` pour `changeRf`, via `EmailTemplateRepository::findOneForWorkflowAndTransition()`). Un
      modèle en brouillon (`isActive = false`) est ignoré au profit du template par défaut.
    - Rend le mail en sandbox via `EmailTemplateRenderer` : sujet + variante `parcours` / `parcours_par_defaut`, corps
      HTML, corps texte brut `bodyText`, habillage + signature `mails/_signature_oreof.html.twig` si
      `useBaseLayout = true`, URL absolue dans `context.url`, et surcharge optionnelle des notifications applicatives
      in-app (`inAppTitle` / `inAppBody`) via `renderInApp()`.
    - En cas d'erreur Twig/sandbox au rendu d'un modèle personnalisé (email ou in-app), journalise un avertissement et
      bascule automatiquement sur le comportement par défaut.
    - Sinon utilise le template Twig par défaut dédié `templates/mails/workflow/<wf>/<transition>.html.twig` (ou
      minuscule sur disque, ex. `changerf/` — toutes les transitions des 5 workflows en disposent), avec
      `templates/mails/workflow/default.html.twig` en repli de sécurité.
    - Envoie les mails asynchrones via `WorkflowEmailNotification` (`async_email`), avec les copies Cc attachées au
      premier envoi (ou seules si tous les utilisateurs ont désactivé les emails).
5. **Variables exposées (`src/Email/Vars/`, `src/Service/VariableRegistry.php`)** :
    - Providers : `user`, `formation`, `parcours`, `dpe` (`DpeVariableProvider`), `changeRf`
      (`ChangeRfVariableProvider`), `context` (`ContextVariableProvider` incluant `context.actor`, `context.url`,
      `context.motif`, `context.date`, `context.composante`, `context.fiche`).
6. **Préférences individuelles (`NotificationPreferenceResolver`, `NotificationSettingsService`)** :
    - Par défaut, tout utilisateur reçoit les emails et les notifications in-app (`true`/`true`).
    - Héritage `Global → Workflow → Étape → Transition` (`fromPlace` + `transitionName`) configurable sur
      `/utilisateur/mes-notifications`. Les places à `process: false` disposant de transitions sortantes (ex.
      `tacite_reconduction`) restent exposées.

## Interfaces d'administration

- `/administration/notification/liste` (`NoticationListeController`) : matrice par workflow (5 onglets avec compteur
  dynamique de transitions), recherche, filtre « Profils mailing uniquement », configuration des destinataires directs /
  spéciaux et copies (`POST /administration/notification/liste/complement`) avec résumé au survol, et badge de modèle
  (`Par défaut`, `Personnalisé · Actif`, `Personnalisé · Brouillon`) + lien création/édition.
- `/administration/config/email` (`ConfigEmailController`) :
    - Index filtrable avec badges d'options (`variante(s)`, `Signature ORéOF`, `Texte brut`, `In-app`), statut `Actif` /
      `Brouillon`, bascule rapide (`POST /{id}/toggle`) et suppression via `DELETE` (`_method=DELETE`).
    - Éditeur en sandbox (`EmailTemplateRenderer`) : unicité par clé fonctionnelle (`UniqueEntity` + index SQL
      `uniq_email_template_workflow`), validation Twig/sandbox à l'enregistrement + avertissements non bloquants pour
      variables `namespace.cle` inconnues (`findUnknownVariables()`), variantes de sujet guidées (`subjectParcours` /
      `subjectParcoursDefaut`), barre de mise en forme HTML, filtre de variables + insertion au curseur dans le dernier
      champ actif, pré-remplissage / bouton « Charger le modèle par défaut » (`DefaultEmailTemplateLoader`,
      `GET /default-template`), aperçu isolé `<iframe sandbox="">` (`POST /preview/render`) et bouton « M'envoyer un
      test » (`POST /send-test`).
