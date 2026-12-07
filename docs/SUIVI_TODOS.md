# Fichier de suivi des TODOs — ORéOF v2

Ce document recense l'ensemble des `TODO` et points d'attention identifiés dans `src/`, `assets/` et `templates/`.  
Il sert de feuille de route pour les traiter progressivement par priorité et domaine fonctionnel.

---

## Synthèse par niveau de priorité

| Priorité                                     | Domaine principal                                                                 | Nombre de points |
|:---------------------------------------------|:----------------------------------------------------------------------------------|:-----------------|
| **P1 — Critique & Intégrité métier**         | Calculs de structure, diffs, sécurité des raccrochages et complétude DPE          | 11               |
| **P2 — Exports & Documents officiels**       | Maquettes MCCC Licence (watermarks, dates de vote), Plaquettes, Exports PDF/Excel | 11               |
| **P3 — Ergonomie, Stimulus & Notifications** | Écouteurs JS, soumissions composante, emails automatiques, alertes                | 10               |
| **P4 — Dette technique & Nettoyage**         | Gabarits dépréciés, doublons de vues, harmonisations mineures                     | 11               |

---

## P1 — Intégrité métier, Diffs de structure & Raccrochages

Ces éléments touchent à la cohérence de la base de données, au calcul des modifications de maquette et aux contrôles de
saisie.

- [ ] **1. Prise en compte des EC enfants / EC à choix dans le versioning de structure**
    - **Fichier :** [
      `src/Service/VersioningStructure.php:296`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/VersioningStructure.php#L296)
    - **Code actuel :**
      `// todo: gérer si un EC est ajouté avec des enfants if ($ecNouveau->elementConstitutif->getNatureUeEc()?->isChoix()) {`
    - **Objectif :** Comparer récursivement les enfants lors de l'ajout d'un EC à choix dans une nouvelle version de
      structure.

- [ ] **2. Sécurisation de l'accès aux clés de tableau dans le versioning**
    - **Fichier :** [
      `src/Service/VersioningStructure.php:611`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/VersioningStructure.php#L611)
    - **Code actuel :** `//todo: test d'array_key_exists`
    - **Objectif :** Éviter les warnings/erreurs d'offset PHP 8.x lors de la comparaison des structures.

- [ ] **3. Gestion des ajouts / suppressions globales d'UEs et Semestres dans l'extraction de diff**
    - **Fichier :** [
      `src/Service/VersioningStructureExtractDiff.php:31, 33, 52, 53`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/VersioningStructureExtractDiff.php#L31)
    - **Code actuel :**
        - L.31: `public array $diffAdd = []; //todo: a gérer`
        - L.33: `public array $diffRemove = [];//todo: a gérer`
        - L.52: `//todo: gérer le cas d'ajout d'une UE, voire d'un Semestre`
        - L.53: `//todo: gérer le cas d'une suppression EC, UE, Semestre entre ancien et nouveau`
    - **Objectif :** Tracer proprement dans le diff structurel les suppressions complètes et ajouts complets d'UE ou de
      Semestre entre deux versions de DPE.

- [ ] **4. Prise en compte du Quitus EC dans l'extraction de diff**
    - **Fichier :** [
      `src/Service/VersioningStructureExtractDiff.php:524`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/VersioningStructureExtractDiff.php#L524)
    - **Code actuel :** `$quitus = false; //todo: $ec->isQuitus();`
    - **Objectif :** Récupérer la valeur réelle de quitus sur l'EC au lieu d'une valeur forcée à `false`.

- [ ] **5. Contrôle de saisie : interdiction % TP si épreuve unique de CC**
    - **Fichier :** [
      `src/Service/VersioningStructureExtractDiff.php:687`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/VersioningStructureExtractDiff.php#L687)
    - **Code actuel :** `//todo: interdire la saisie d'un pourcentage de TP si une seule épreuve de CC`
    - **Objectif :** Imposer la règle de gestion MCCC sur les épreuves uniques.

- [ ] **6. Cas des EC sans heure / extra-académiques lors de la copie de parcours**
    - **Fichier :** [
      `src/Service/ParcoursCopyData.php:270, 468`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/ParcoursCopyData.php#L270)
    - **Code actuel :** `//todo: gérer l'info "EC sans heure" dans la fiche ? Cas des EC extra académique ?`
    - **Objectif :** Ne pas bloquer la copie ou la complétude pour les EC spécifiques sans volume horaire présentiel.

- [ ] **7. Persistance des issues d'onglets dans le tabState**
    - **Fichier :** [
      `src/Service/Formation/FormationTabCompletionChecker.php:57`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/Formation/FormationTabCompletionChecker.php#L57)
    - **Code actuel :** `//todo: sauvegarder les issues dans le tabState ?`
    - **Objectif :** Permettre au header et à la navigation d'accéder directement au détail des manques sans recalculer
      l'intégralité du checker.

- [ ] **8. Raccrochage d'UE/Semestre : fiabiliser l'accès à l'indice [0] du parcours**
    - **Fichiers :**
        - [
          `templates/structure/ue/_raccrocher.html.twig:24`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/structure/ue/_raccrocher.html.twig#L24)
        - [
          `templates/structure/semestre/_raccrocher.html.twig:32`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/structure/semestre/_raccrocher.html.twig#L32)
    - **Code actuel :** `{# todo: le 0 n'est pas idéal, est-ce que ca marche à chaque fois ?? #}`
    - **Objectif :** Utiliser une méthode dédiée `getParcoursPrincipal()` ou sécuriser l'affichage si le tableau
      contient plusieurs parcours raccrochés.

- [ ] **9. Verrouillage modal MCCC si UE ou Semestre raccroché**
    - **Fichier :** [
      `templates/element_constitutif/_mcccEcModal.html.twig:16`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/element_constitutif/_mcccEcModal.html.twig#L16)
    - **Code actuel :** `{# todo: Si UE ou Semestre raccroché mettre le modal non editable et impossible spécifique #}`
    - **Objectif :** Empêcher la modification locale d'un EC si sa structure parente est mutualisée/raccrochée depuis un
      autre parcours.

- [ ] **10. Vérification des droits d'accès CFVU dans les listes d'EC**
    - **Fichiers :**
        - [
          `templates/typeDiplome/default/liste-ec/_ec.html.twig:14, 52`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/typeDiplome/default/liste-ec/_ec.html.twig#L14)
        - [
          `templates/typeDiplome/m2e/liste-ec/_ec.html.twig:14, 50`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/typeDiplome/m2e/liste-ec/_ec.html.twig#L14)
    - **Code actuel :** `{# todo: isGranted ? #}`
    - **Objectif :** Standardiser les conditions avec le voter de sécurité ORéOF plutôt qu'un helper ad-hoc.

- [ ] **11. Workflow extension : gestion DPE depuis Formation et transition soumis_central**
    - **Fichier :** [
      `src/Twig/WorkflowExtension.php:211, 235, 254`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Twig/WorkflowExtension.php#L211)
    - **Code actuel :**
        - L.211/235: `GetDpeParcours::getFromFormation($entity); //todo: comment gérer depuis Formation?`
        - L.254: `//todo: soumis_central que si pas SES ou Admin. SES peut encore gérer sur cette étable`
    - **Objectif :** Clarifier les règles d'affichage des boutons de transition selon que l'on se trouve sur une
      formation ou un parcours.

---

## P2 — Exports & Documents officiels (MCCC, Plaquettes, PDF, Excel)

- [ ] **12. Licence MCCC : Ajout d'un Watermark selon le statut définitif / provisoire**
    - **Fichiers :**
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php:36`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php#L36)
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php:42`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php#L42)
    - **Code actuel :** `//todo: ajouter un watermark sur le doc ou une mention que la mention est définitive ou pas.`
    - **Objectif :** Afficher un filigrane « PROJET » ou « VALIDÉ CFVU » sur l'export Excel/PDF des MCCC Licence.

- [ ] **13. Licence MCCC : Date de vote CFVU dans le cartouche**
    - **Fichiers :**
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php:37`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php#L37)
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php:43`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php#L43)
    - **Code actuel :** `//todo: gérer la date de vote`
    - **Objectif :** Récupérer la date de vote enregistrée dans la campagne ou l'historique DPE et l'inscrire dans
      l'en-tête.

- [ ] **14. Licence MCCC : Impact de la structure DTO sur la boucle UEs**
    - **Fichiers :**
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php:158`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php#L158)
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php:249`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php#L249)
    - **Code actuel :** `//todo: changement ici avec modif du DTO ? un impact ?`
    - **Objectif :** Valider la stabilité de l'itération des UEs avec le DTO actuel.

- [ ] **15. Licence MCCC : Écriture du code EC dans Excel**
    - **Fichiers :**
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php:503`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMccc.php#L503)
        - [
          `src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php:546`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/TypeDiplome/Diplomes/Licence/Services/LicenceMcccVersion.php#L546)
    - **Code actuel :**
      `$this->excelWriter->writeCellXY(self::COL_NUM_EC, $ligne, $ec->getCode());//todo: gérer les cas`
    - **Objectif :** Gérer les codes EC vides, générés ou temporaires.

- [ ] **16. Export Annexes : Type de recrutement dynamique**
    - **Fichier :** [
      `src/Service/Offre/OffreAnnexesExportService.php:1544`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Service/Offre/OffreAnnexesExportService.php#L1544)
    - **Code actuel :**
      `$typeRecrutement = in_array($diplCode, ['BUT', 'DEUST', 'CPI'], true) ? 'Sélective' : 'Non sélective'; //todo: comment rendre dynamique ?`
    - **Objectif :** Déterminer la sélectivité depuis la configuration du TypeDiplome ou de la mention au lieu d'une
      liste statique en dur.

- [ ] **17. Export Synthèse modifications : UE/EC à choix**
    - **Fichier :** [
      `templates/pdf/synthese_modifications.html.twig:55`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/pdf/synthese_modifications.html.twig#L55)
    - **Code actuel :** `{# todo: gérer les UE/EC à choix #}`
    - **Objectif :** Afficher distinctement les groupements d'options et choix dans le rapport de synthèse PDF.

- [ ] **18. Export BCC : Spécificité BUT**
    - **Fichier :** [
      `templates/pdf/bcc_export.html.twig:4`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/pdf/bcc_export.html.twig#L4)
    - **Code actuel :** `{# todo: attention, si BUT différent, dépendre du type de formation #}`
    - **Objectif :** Adapter le gabarit de compétences à l'architecture spécifique de l'APC / BUT.

- [ ] **19. Plaquette PDF : Structure des sections présentation et inscription**
    - **Fichiers :**
        - [
          `templates/pdf/plaquette/_presentationFormation.html.twig:3`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/pdf/plaquette/_presentationFormation.html.twig#L3)
        - [
          `templates/pdf/plaquette/_inscription.html.twig:1`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/pdf/plaquette/_inscription.html.twig#L1)
    - **Code actuel :** `{# todo: ne doit pas être là? #}` & `{# todo: par parcours uniquement ? #}`
    - **Objectif :** Confirmer le périmètre d'affichage des inscriptions (niveau mention vs niveau parcours).

---

## P3 — Stimulus JS, Formulaires & Notifications

- [ ] **20. Contrôleur Composante : Traitement en lot via Fetch/FormData**
    - **Fichier :** [
      `assets/controllers/composante/gestion_controller.js:50`](file:///Users/davidannebicque/Sites/oreof/oreofv2/assets/controllers/composante/gestion_controller.js#L50)
    - **Code actuel :** `// TODO: soumettre via fetch ou FormData vers la route appropriée`
    - **Objectif :** Finaliser l'appel asynchrone vers l'action de validation par lot des formations de la composante.

- [ ] **21. Contrôleur UE : Règle dynamique des crédits selon type de diplôme**
    - **Fichier :** [
      `assets/controllers/structure/ue_controller.js:73`](file:///Users/davidannebicque/Sites/oreof/oreofv2/assets/controllers/structure/ue_controller.js#L73)
    - **Code actuel :** `// todo: vérifier les valeurs avec le type de diplôme (6 pour les L par exemple)`
    - **Objectif :** Adapter la valeur cible par défaut de crédits ECTS par UE (ex: 6 pour Licence, 30 par semestre,
      etc.).

- [ ] **22. Contrôleur UE : Avertissement sur modification de structure**
    - **Fichier :** [
      `assets/controllers/ue_controller.js:31`](file:///Users/davidannebicque/Sites/oreof/oreofv2/assets/controllers/ue_controller.js#L31)
    - **Code actuel :** `//todo: remettre warning si changement et les risques`
    - **Objectif :** Afficher une alerte claire lorsque l'utilisateur modifie une UE rattachée à plusieurs parcours.

- [ ] **23. Écouteurs d'événements dans le parcours (Step 3)**
    - **Fichier :** [
      `assets/controllers/parcours/step3_controller.js:54`](file:///Users/davidannebicque/Sites/oreof/oreofv2/assets/controllers/parcours/step3_controller.js#L54)
    - **Code actuel :** `// todo: trouver le moyen de supprimer l'event sinon l'ancien reste actif`
    - **Objectif :** Utiliser `AbortController` ou `removeEventListener` dans la méthode `disconnect()` de Stimulus pour
      éviter les écouteurs zombies.

- [ ] **24. MCCC BUT : Modernisation du message d'erreur**
    - **Fichier :** [
      `assets/controllers/mccc/but_controller.js:41`](file:///Users/davidannebicque/Sites/oreof/oreofv2/assets/controllers/mccc/but_controller.js#L41)
    - **Code actuel :**
      `document.getElementById('erreur').innerHTML = message // todo: mettre un alert... Live component en changeant le data ?`
    - **Objectif :** Utiliser le composant Toast unifié ou une alerte Twig/Stimulus.

- [ ] **25. État d'avancement des onglets : calcul final**
    - **Fichier :** [
      `assets/js/calculEtatStep.js:48`](file:///Users/davidannebicque/Sites/oreof/oreofv2/assets/js/calculEtatStep.js#L48)
    - **Code actuel :** `//   await updateEtatOnglet(url, `onglet${step}`, prefix)// todo: mettre à la fin`
    - **Objectif :** Réactiver ou supprimer l'appel selon le mécanisme actuel d'auto-save.

- [ ] **26. Notification email : Accès utilisateur validé**
    - **Fichier :** [
      `src/EventSubscriber/UserAccesSubscriber.php:150`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/EventSubscriber/UserAccesSubscriber.php#L150)
    - **Code actuel :** `//todo: envoyer un mail au DPE pour lui dire que la demande a été validée`
    - **Objectif :** Déclencher l'envoi d'un email de confirmation au demandeur lors de l'attribution des droits.

- [ ] **27. Notification email : Préférence de réception pour les fiches EC**
    - **Fichier :** [
      `src/EventSubscriber/WorkflowEcMailSubscriber.php:47`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/EventSubscriber/WorkflowEcMailSubscriber.php#L47)
    - **Code actuel :** `//todo: check si le responsable de formation accepte le mail`
    - **Objectif :** Respecter les préférences de notification de l'utilisateur.

- [ ] **28. Emails de workflow : Liens directs et cas parcours/mention**
    - **Fichiers :**
        - [
          `templates/mails/workflow/dpeParcours/valider_central_sans_cfvu.html.twig:5`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/mails/workflow/dpeParcours/valider_central_sans_cfvu.html.twig#L5)
        - [
          `templates/mails/workflow/dpeParcours/valider_conseil_sans_cfvu.html.twig:9, 13`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/mails/workflow/dpeParcours/valider_conseil_sans_cfvu.html.twig#L9)
        - [
          `templates/mails/workflow/dpeParcours/valider_cfvu.html.twig:20`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/mails/workflow/dpeParcours/valider_cfvu.html.twig#L20)
    - **Code actuel :** Liens directs vers la fiche descriptive parcours/formation et vérification du cas formation vs
      parcours.

---

## P4 — Dette technique, Nettoyage & Templates obsolètes

- [x] **29. Refactorisation création de centre pour un parcours**
    - **Fichier :** [
      `src/EventSubscriber/AddCentreParcoursSubscriber.php:48`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/EventSubscriber/AddCentreParcoursSubscriber.php#L48)
    - **Statut :** **Fait** — Dépendances injectées et imports inutilisés retirés (`MailerInterface`,
      `ParcoursRepository`), TODO nettoyé.

- [ ] **30. Page Mutualisations : Refonte**
    - **Fichier :** [
      `templates/mutualise/index.html.twig:2`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/mutualise/index.html.twig#L2)
    - **Statut :** **Doute / À valider** — Assistant de mutualisation legacy en Bootstrap sous `/mutualise`, non présent
      dans la barre de navigation Tailwind v2. À confirmer s'il faut le déprécier ou refondre les composants sous
      Stimulus/Tailwind.

- [x] **31. Page d'accueil / Dashboard : Nettoyage faux-positifs**
    - **Fichier :** [
      `templates/default/index.html.twig:4`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/default/index.html.twig#L4)
    - **Statut :** **Fait** — Bloc mort commenté et faux-positifs nettoyés.

- [x] **32. Templates dépréciés EC**
    - **Fichiers :**
        - [
          `templates/element_constitutif/new.html.twig:1`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/element_constitutif/new.html.twig#L1)
        - [
          `templates/element_constitutif/new_enfant.html.twig:9`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/element_constitutif/new_enfant.html.twig#L9)
        - [
          `templates/element_constitutif/_structureEcNonEditable.html.twig:15`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/element_constitutif/_structureEcNonEditable.html.twig#L15)
    - **Statut :** **Fait** — Commentaires obsolètes retirés, templates documentés.

- [x] **33. Vues historiques Formation v1**
    - **Fichiers :**
        - [
          `templates/formation/_fichesListe.html.twig:1`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/formation/_fichesListe.html.twig#L1)
        - [
          `templates/formation/show.html.twig:3, 92`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/formation/show.html.twig#L3)
        - [
          `templates/formation/show.versioning.html.twig:28`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/formation/show.versioning.html.twig#L28)
    - **Statut :** **Fait** — En-têtes dépréciés propres ajoutés avec renvoi vers `formation_v2/voir.html.twig`, code
      mort v1 supprimé.

- [x] **34. Périmètre de la section Inscription dans parcours v2 et formation v2**
    - **Fichiers :**
        - [
          `templates/parcours_v2/sections/_inscription.html.twig:1`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/parcours_v2/sections/_inscription.html.twig#L1)
        - [
          `templates/formation_v2/sections/_inscription.html.twig:1`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/formation_v2/sections/_inscription.html.twig#L1)
    - **Statut :** **Fait** — TODO nettoyé ; l'aiguillage est proprement géré par la condition `formation.hasParcours`.

- [x] **35. Filtre DPE sur le composant d'historique des PV**
    - **Fichier :** [
      `templates/components/historique_pv.html.twig:5`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/components/historique_pv.html.twig#L5)
    - **Statut :** **Fait** — Filtrage déjà opéré en amont par `HistoriquePvComponent.php`, TODO superflu supprimé.

- [x] **36. Vérification formation dans FormationStateComponent**
    - **Fichier :** [
      `src/Twig/Components/FormationStateComponent.php:197`](file:///Users/davidannebicque/Sites/oreof/oreofv2/src/Twig/Components/FormationStateComponent.php#L197)
    - **Statut :** **Fait** — Ajout de la vérification `$this->getEtatFormation() !== EtatProcessMentionEnum::COMPLETE`
      avant de marquer l'état de publication comme `COMPLETE`.

- [x] **37. Création automatique de fichier pour un EC sans fichier attaché**
    - **Fichier :** [
      `templates/parcours_v2/tabs/_ec.html.twig:89`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/parcours_v2/tabs/_ec.html.twig#L89)
    - **Statut :** **Fait** — Bloc vide `{% else %}` supprimé.

- [x] **38. Rafraîchissement Turbo du décompte d'heures du semestre**
    - **Fichier :** [
      `templates/parcours_v2/tabs/_semestre.html.twig:33`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/parcours_v2/tabs/_semestre.html.twig#L33)
    - **Statut :** **Fait** — Identifiant `id="heures_semestre_{{ semestreParcours.id }}"` ajouté sur le paragraphe pour
      permettre le ciblage précis par Turbo Stream, commentaire nettoyé.

- [x] **39. Ancre parcours dans la liste des structures**
    - **Fichier :** [
      `templates/structure/parcours/_liste.html.twig:39`](file:///Users/davidannebicque/Sites/oreof/oreofv2/templates/structure/parcours/_liste.html.twig#L39)
    - **Statut :** **Fait** — Fichier 100% composé de code mort commenté et non appelé supprimé.
