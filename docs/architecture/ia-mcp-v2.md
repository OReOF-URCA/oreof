# ORéOF v2 · Assistant métier et serveur MCP privé

À mettre à jour si : évolution des handlers, de la validation, des droits par centre, du versioning, des services IA ou du protocole MCP retenu.

**Note de décision du 18 décembre 2026** · [Révision v2 analysée](https://github.com/OReOF-URCA/oreof/tree/db46da5b2c14f8e9d7fd9c70eb954a9c3903b94d) · Proposition à instruire, aucune activation en production.

## Décision proposée

Commencer dans la fiche d’un parcours par **« Expliquer les contrôles » en licence et « Comprendre les volumes » en licence et en BUT**. Le résultat chiffré et les contrôles doivent rester utilisables lorsque le modèle est indisponible. Le premier gain à mesurer est le temps nécessaire pour retrouver la donnée à corriger.

Construire ces lectures une seule fois dans Symfony. L’écran et l’assistant intégré les appellent directement sous l’identité connectée. Un client institutionnel distinct pourra ensuite appeler les mêmes lectures via un serveur MCP privé. Tant que le seul consommateur reste le processus PHP, conserver MCP en environnement de test évite de gérer en production un second chemin d’authentification sans utilisateur identifié.

**Périmètre initial** — établissements et comptes pilotes explicitement activés, un parcours, une campagne, lecture seule. Pas de recherche globale, d’accès public, de SQL libre, de génération de documents officiels, de modification de fiche, de levée de réserve, de transition ou de publication. Les interfaces du prestataire restent inchangées.

Cette analyse statique suit des chemins ciblés du dépôt. Les valeurs en base, le câblage compilé, les permissions effectives en production et la parité avec les écrans restent à tester. Les classes proposées ci-dessous ne sont pas des services déjà livrés.

## 1. Ce que fait réellement v2

### Le diplôme pilote les calculs

[TypeDiplomeResolver](../../src/TypeDiplome/TypeDiplomeResolver.php) suit le parcours, la formation puis le type. Il normalise le libellé court et consulte le localisateur indexé par code dans [services.yaml](../../config/services.yaml). Une clé absente bascule sur `DEFAULT`. Le modèle ne choisit jamais le diplôme. Un type absent, un code inconnu et un type explicitement pris en charge doivent produire trois diagnostics distincts en interne.

[TypeDiplomeHandlerInterface](../../src/TypeDiplome/TypeDiplomeHandlerInterface.php) regroupe structure, MCCC, compétences, exports et validation. L’assistant n’a besoin que d’une petite partie de cette interface. Ne jamais publier automatiquement ses méthodes comme outils.

| Chemin observé | Particularité vérifiable | Décision pour le pilote |
|---|---|---|
| [UniversityHandler](../../src/TypeDiplome/Handler/UniversityHandler.php) | L, LP, M, MEEF et plusieurs autres codes, dont DEFAULT, partagent StructureParcoursLicence et ValideParcoursLicence. | Activer L après recette. Tester chaque autre code avant extension, y compris ceux du même handler. |
| [ButHandler](../../src/TypeDiplome/Handler/ButHandler.php) | Référentiel imposé, calcul BCC spécifique. Pour les MCCC, le contrôle local accepte le sans-note ou une somme pondérée par le nombre d’épreuves strictement supérieure à 99 et au plus égale à 100. | Volumes et ECTS après recette. Un contrôle MCCC local ne prouve pas la conformité du parcours. |
| [M2EHandler](../../src/TypeDiplome/Handler/M2EHandler.php) | `calcul()` délègue à la structure M2E. `getValidator()` lève une exception. | Diagnostic de maquette indisponible. Qualifier les volumes séparément. |
| [DuHandler](../../src/TypeDiplome/Handler/DuHandler.php) et [DaeuHandler](../../src/TypeDiplome/Handler/DaeuHandler.php) | `calcul()` construit la structure via `fromEntity`. Des méthodes restent à compléter. `checkIfMcccValide()` retourne systématiquement vrai. | N’afficher aucune attestation. Vérifier la présence de semestres effectivement agrégés avant de proposer des totaux. |
| DEFAULT ou code hors pilote | Un résultat technique peut être rendu par le handler de repli. | Désactiver l’opération IA par défaut et tracer le code à qualifier. Préserver le comportement actuel des écrans. |

**Pourquoi une somme CM + TD + TP serait trompeuse.** Dans [CalculStructureParcoursBut](../../src/TypeDiplome/Diplomes/But/Services/CalculStructureParcoursBut.php#L190), les ECTS proviennent de l’UE. Les heures sont dédupliquées au semestre par code d’EC, sinon par identifiant. Deux occurrences d’un même EC dans deux UE peuvent donc compter une fois en heures et contribuer à deux UE créditées. Une somme des lignes affichées par un LLM perdrait cette distinction. Vérifier aussi deux EC distincts partageant un code et un ordre de semestre différent de celui de SemestreParcours.

[HeuresEctsFormation](../../src/DTO/HeuresEctsFormation.php) conserve le TE présentiel à part. Son total présentiel additionne CM, TD et TP. Afficher le TE sur une ligne distincte et reprendre les méthodes de total du DTO. Ne pas présenter ces volumes comme une charge enseignant pondérée par groupes. [StructureParcours::addSemestre](../../src/DTO/StructureParcours.php) conditionne l’agrégation formation à `withEcts`. Un agrégat non alimenté doit être signalé comme indisponible, même si les champs numériques sont initialisés à zéro.

### Points à caractériser avant de choisir la source d’un chiffre

1. Relever le chemin et les [options](../../src/TypeDiplome/Dto/OptionsCalculStructure.php) de l’écran faisant référence pour chaque cas. Dans ButHandler, `calculStructureParcours()` omet les options reçues, tandis que `calcul()` les transmet. Le calcul aval consulte notamment `dataFromFicheMatiere`. Comparer les résultats quand fiche et EC divergent, avec et sans options explicites. Une différence de signature ne suffit pas à conclure à un défaut en production.
2. Examiner l’origine des valeurs dans [GetElementConstitutif](../../src/Classes/GetElementConstitutif.php), les EC parents, choix, rattachements et mutualisations. Ne citer une origine que si le calcul la fournit. Ajouter au besoin une trace minimale de résolution dans le calcul existant, sans réimplémenter sa priorité.
3. Distinguer courant, dernière version et dernière CFVU. [StructureParcoursLicence](../../src/TypeDiplome/Diplomes/Licence/StructureParcoursLicence.php) a un chemin de versioning spécifique. [StructureParcoursBut](../../src/TypeDiplome/Diplomes/But/StructureParcoursBut.php) délègue les deux calculs à la même méthode. Appeler `calculVersioning()` sur un parcours courant ne sélectionne pas une archive. Utiliser [VersioningParcours](../../src/Service/VersioningParcours.php), identifier la référence réellement chargée et contrôler son accès. Si elle manque, afficher « comparaison impossible ». Aucun remplacement silencieux de N-1 par une autre version.

### Validation, workflow et cohérence répondent à trois questions différentes

| Question | Source | Limite de la réponse |
|---|---|---|
| Quels contrôles ont échoué ? | [ValideParcoursLicence](../../src/TypeDiplome/Diplomes/Licence/ValideParcoursLicence.php) et [ValidationResult](../../src/Service/Validation/Dto/ValidationResult.php) | Le parcours collecte les anomalies des semestres. Pour les statuts détaillés UE/EC, vérifier les résultats au niveau semestre. Conserver code, portée, gravité et message. |
| Puis-je soumettre ? | [Workflows](../../config/packages/workflow.yaml), état du DpeParcours, conditions de transition et droits de l’acteur | Une absence d’anomalie ne garantit aucune transition. Distinguer validation administrative et publication. Prévoir une lecture sans exécution des handlers d’action. |
| Le descriptif semble-t-il cohérent ? | [Indicateur de cohérence](../composants/coherence-ia.md) | Avis éditorial informatif réservé aux admins. Aucun effet sur les deux réponses précédentes. |

[ValideParcoursBut](../../src/TypeDiplome/Diplomes/But/ValideParcoursBut.php) renvoie un ValidationResult neuf aux trois niveaux examinés. L’assistant doit répondre « Le contrôle global du BUT n’est pas disponible par ce service ». Cette observation ne préjuge pas des contrôles réalisés ailleurs dans ORéOF.

## 2. Exploiter les fonctions IA déjà disponibles

- [Synthèse des modifications](../composants/synthese-ia.md) — conserver le rapport déterministe de FicheMatiereDiffAnalyzer, sa référence et le repli local. [FicheMatiereAiSynthesizer](../../src/Service/Ai/FicheMatiereAiSynthesizer.php) utilise son propre client HTTP et une clé liée à l’empreinte du rapport. Réutiliser ce modèle de comparaison pour les parcours. Tout impact réglementaire suggéré doit être confirmé par un humain.
- [Cohérence](../../src/Controller/CoherenceController.php) — conserver la restriction ROLE_ADMIN, les tolérances et le caractère non bloquant. Ne pas exposer les motifs de tolérance ou la relance d’analyse par le MCP. Une future aide rédactionnelle pour un enseignant utilisera uniquement son texte autorisé et une permission distincte.
- [LlmClient](../../src/Service/Ai/LlmClient.php) — la configuration établissement puis environnement et les appels compatibles chat/completions existent déjà. Tester la parité des deux chemins HTTP avant de mutualiser délais, filtrage, métriques et repli. Pour une explication guidée, un appel structuré suffit. Évaluer Symfony AI uniquement si le dialogue nécessite plusieurs appels d’outils et si le modèle retenu les gère correctement.

## 3. Une lecture métier commune, deux modes d’accès

```mermaid
flowchart TD
    A["Écran Symfony UX"] --> B["Lecture applicative"]
    C["Assistant intégré"] --> B
    D["Client institutionnel autorisé"] --> E["MCP privé"]
    E --> B
    B --> F["Droits, campagne et capacités"]
    F --> G["TypeDiplomeResolver et handler"]
    F --> H["VersioningParcours"]
    G --> I["Résultat filtré et sourcé"]
    H --> I
```

**Exemple proposé** — `src/Service/LectureParcours/LireVolumesParcours.php` reçoit le contexte authentifié et une référence de parcours. Il charge le parcours dans la campagne autorisée, contrôle la lecture, vérifie que l’opération a été qualifiée pour ce diplôme, appelle `TypeDiplomeResolver::fromParcours()` puis le chemin de calcul validé à la recette. Un projecteur transforme StructureParcours en résultat borné. Le contrôleur, l’outil PHP et l’adaptateur MCP ne contiennent aucune formule.

Ajouter un registre de capacités par opération à côté des handlers. Il décrit la couverture vérifiée et la disponibilité, sans recopier de règles pédagogiques. Rendre observable le recours à DEFAULT au niveau du résolveur, sans dupliquer sa table de codes. Une nouvelle capacité est fermée tant qu’un test métier ne l’a pas qualifiée. Cette séparation reste compatible avec la [maquette modulaire proposée](maquette-modulaire.md), sans dépendre de sa réalisation.

### Contrat de lecture proposé

| Outil | Entrées autorisées | Résultat et garde-fou |
|---|---|---|
| `lire_capacites_parcours` | Référence du parcours actif | Opérations accessibles après contrôle du sujet. Aucun inventaire des autres parcours. |
| `lire_volumes_parcours` | Parcours, semestre facultatif appartenant au parcours | Heures par modalité, TE séparé, ECTS, source et périmètre. Aucun paramètre libre de calcul. |
| `lire_controles_maquette` | Parcours, filtre de gravité facultatif | Contrôles couverts, anomalies paginées, liens internes reconstruits par Symfony. L uniquement au départ. |
| `comparer_derniere_cfvu` · phase 2 | Parcours | Référence datée, différences déterministes, éléments non comparables. Autoriser les deux côtés avant de calculer. |
| `lire_etat_dpe` · phase 2 | Parcours | État, conditions consultables et actions réellement ouvertes à l’utilisateur, sans transition. |

Exemple fictif d’une réponse métier avant reformulation, pour un utilisateur déjà autorisé.

```json
{
  "schema": 1,
  "campagne": "2027-2028",
  "parcours": "p-exemple",
  "diplome": "BUT",
  "reference": "courant",
  "operation": "lire_controles_maquette",
  "couverture": "indisponible",
  "motif": "VALIDATEUR_NON_QUALIFIE",
  "anomalies": null,
  "conclusion": null
}
```

Pour chaque opération, distinguer couverture complète sur les règles annoncées, partielle, indisponible et non applicable. Un tableau vide signifie que les contrôles exécutés n’ont rien remonté. Une erreur technique a son propre statut. Aucun de ces états ne remplace un refus d’accès, qui reste générique et ne révèle aucune métadonnée.

### Expérience utilisateur

Dans l’onglet maquette, afficher le diplôme, la campagne et la référence au-dessus des faits vérifiés. Proposer « Expliquer » sur chaque anomalie. Le modèle reçoit le message, la règle disponible et les faits autorisés. Il reformule et suggère où vérifier. Symfony affiche les chiffres, les liens et la gravité directement depuis le résultat. Si le texte mentionne une référence inconnue ou contredit les chiffres, revenir au message métier. Conserver un lien utilisable au clavier et annoncer le résultat asynchrone aux lecteurs d’écran.

Exemple de restitution en BUT après déduplication tracée et vérifiée : « Cet EC apparaît dans deux UE du semestre. Son volume horaire est compté une seule fois. » Sans trace, présenter seulement le total et un accès au détail. Mesurer si l’explication apporte davantage que la règle affichée seule.

## 4. Sécurité du MCP privé et de l’assistant

### Même décision quel que soit le canal

[security.yaml](../../config/packages/security.yaml) configure le formulaire, CAS, le changement d’utilisateur et une règle PUBLIC_ACCESS pour `^/api` après exception documentaire. Cette règle ne décrit pas les contrôles internes des contrôleurs. Créer une route dédiée `/mcp/metier`, hors des exports publics, avec pare-feu spécifique placé avant main et règle d’accès explicite. Aucun branchement sur les routes de publication. En mode intégré seul, ne déclarer aucune route MCP.

[RessourceVoter](../../src/Security/Voter/RessourceVoter.php) normalise le sujet Parcours vers plusieurs ressources et gère SHOW, EDIT et MANAGE. Un couple route/sujet explicite peut produire une décision différente. [ParcoursAccessVoter](../../src/Security/Voter/ParcoursAccessVoter.php) vérifie notamment un lien de responsabilité. Ni ce lien seul, ni un rôle général ne suffisent à définir le contenu exportable. [BaseController](../../src/Controller/BaseController.php) s’appuie sur DataUserSession pour la campagne et l’établissement. Un appel sans session doit reconstruire ce contexte explicitement.

1. Associer l’identité authentifiée à un utilisateur ORéOF actif. Résoudre côté serveur établissement, campagne, profils et centres autorisés. Refuser toute ambiguïté. Ne jamais accepter utilisateur, rôle ou route de permission dans les arguments du modèle.
2. Appliquer l’intersection entre fonctionnalités activées, client approuvé, portée du jeton, autorisation métier de l’écran correspondant et capacité du diplôme. Une portée ne crée aucun droit métier. Tester la forme réelle du sujet par écran avant activation.
3. Filtrer dès la requête, avant pagination, comptage ou agrégation. Recontrôler chaque objet, y compris une [fiche matière](../../src/Security/Voter/FicheMatiereVoter.php), une archive ou une référence mutualisée. Autoriser le total visible sur le parcours sans divulguer les autres utilisateurs de la fiche. Si la comparaison requiert une source interdite, ne pas fournir le delta.
4. Filtrer la découverte des outils et contrôler à nouveau chaque appel, y compris direct. Désactiver les usages IA et MCP en impersonation pendant le pilote. Revalider les droits à la restitution d’un travail différé et à chaque lecture en cache.

| Profil pilote | Autoriser si les droits existants le permettent | Refuser dans le pilote |
|---|---|---|
| Responsable ou coresponsable | Volumes et contrôles du parcours autorisé | Autre composante, historique non autorisé, diagnostic admin |
| Direction de composante | Même lecture par parcours dans son périmètre | Agrégat transversal ou données nominatives |
| Service central ou administration | Même catalogue limité, sur objets autorisés | Publication, changement d’état, accès aux secrets et tolérances |
| Client inconnu, compte désactivé ou accès révoqué | Rien | Découverte métier et exécution |

### Étendre au second client sans élargir les droits

- Pour le MCP HTTP interne, retenir un client institutionnel enregistré et un serveur d’autorisation agréé par la DSI. Authentification utilisateur via le SSO de l’établissement en amont. Pour la délégation, OAuth 2.1, code avec PKCE, jeton court destiné à cette ressource MCP, vérification de l’émetteur, audience, expiration, portée et signature ou introspection. Publier les métadonnées de ressource protégée. Ne jamais transférer de ticket CAS, cookie Symfony ou jeton d’un autre service au modèle.
- Démarrer avec `oreof:volumes:read` et `oreof:controles:read`. Pas de compte technique administrateur partagé. TLS, filtrage réseau, contrôle Origin lorsqu’il est présent, aucun CORS ouvert, pas de réutilisation d’une session MCP comme preuve d’identité. Pour l’appel intégré, conserver la session Symfony et protéger les actions POST par CSRF.
- Schémas stricts, taille et durée bornées. Seuils de départ à ajuster en recette : 5 appels par question, 20 anomalies par page, 30 secondes par réponse, quota par compte et client. Annuler les boucles et limiter les requêtes simultanées. Ne jamais accepter une URL, du SQL ou un nom de service à exécuter.
- Considérer tout texte saisi ou importé comme contenu non fiable. Convertir le HTML en texte, séparer données et consignes, exclure liens externes et pièces jointes. Le modèle ne peut ni changer le parcours actif ni étendre ses outils. Contrôler le schéma de sortie et échapper le rendu.
- Un MCP interne ne garantit pas que les données restent à l’université. Par défaut, utiliser un modèle institutionnel approuvé ou la restitution déterministe. Avant tout fournisseur distant, faire valider par DSI et DPO les champs autorisés, la destination, la rétention et les conditions de réutilisation. Restreindre les destinations HTTP par configuration. Exclure noms, courriels, PV, notes internes et secrets du pilote.
- Éviter le cache conversationnel partagé. Si nécessaire, isoler les résultats par établissement, acteur, droits, campagne, version, options, modèle et version du prompt. Journaliser identifiant de corrélation, acteur interne, client, outil, référence, décision, durée et volume, sans jeton, prompt ou réponse brute. Définir la durée de conservation avant mise en production. Prévoir révocation du client et coupure par établissement indépendantes de l’IA intégrée.

Références techniques à figer au lancement : [autorisation MCP](https://modelcontextprotocol.io/specification/latest/basic/authorization), [transports](https://modelcontextprotocol.io/specification/latest/basic/transports), [intégration Symfony](https://ai.symfony.com/cookbook/build-an-mcp-server). Tester la compatibilité des versions client, SDK et fournisseur d’identité avant de retenir un bundle.

## 5. Plan de livraison depuis v2

Chaque lot part de la dernière v2 intégrée et fait l’objet d’une PR indépendante vers v2. Les fonctions restent désactivées par défaut. Les premiers lots ne nécessitent ni refonte des entités ni base vectorielle.

| Lot | Travail et responsable proposé | Critère de passage |
|---|---|---|
| 0 · Caractérisation | Développement + référents L et BUT. Identifier écran de référence, options, campagnes et couples permission/sujet. Établir des fixtures anonymisées. | Résultats attendus signés par les deux référents. Toute divergence inexpliquée bloque uniquement la capacité concernée. |
| 1 · Lecture sans IA | Développement. Livrer LireVolumesParcours, LireControlesMaquette, registre de capacités et projections. Vérifier absence d’écriture métier et de lancement de jobs. | Parité exacte avec les cas de référence et aucun accès hors périmètre. Résultat exploitable sans LLM. |
| 2 · Aide intégrée | Équipe UX et responsables pilotes. Ajouter explication sur demande, source, retour utilisateur et repli. Comparer à l’écran sans IA sur les mêmes tâches. | Toutes les valeurs affichées proviennent du serveur. Aucun faux avis de conformité. Temps médian de localisation réduit, sans hausse des corrections erronées. |
| 3 · Comparaison CFVU | Scolarité + développement. Étendre le rapport de différences à un parcours avec référence explicite. Générer un brouillon relu. | Écarts reproductibles, source accessible, absence de référence et changements de périmètre signalés. |
| 4 · MCP privé | DSI + développement. Choisir le second client, tester OAuth et les trois premières lectures en préproduction. Rejouer les tests des lots 0 et 1 via le protocole. | Même résultat filtré et mêmes refus que l’application. Révocation et arrêt d’urgence testés. Sans second client, arrêt au démonstrateur. |
| 5 · Extensions | Gouvernance métier. Qualifier LP, M, M2E, DU et DAEU opération par opération. Étudier l’impact des mutualisations et les synthèses agrégées. | Une matrice de couverture et des tests de confidentialité par extension. Aucun élargissement automatique. |

### Jeu minimal de recette

| Scénario | Attendu |
|---|---|
| Licence sans semestre, semestre incomplet, règle ECTS en erreur | Reprendre les codes réels dont NO_SEMESTER, sans inventer de règle ni de blocage DPE. |
| BUT avec EC répété, TE, distanciel et UE créditées | Reproduire heures et crédits de l’écran, expliquer uniquement les contributions tracées. |
| Options désactivées, EC rattaché, heures de fiche différentes, deux calculs successifs | Absence de faux zéro, résultat indépendant de l’appel précédent. |
| BUT sans anomalies renvoyées, M2E sans validateur, DU/DAEU, code inconnu | Aucun verdict positif par défaut, aucune exception brute remontée. |
| Dernière version distincte de la CFVU, archive manquante ou changement d’accréditation | Identifier les deux références. Refuser les rapprochements ambigus. |
| Identifiant substitué, fiche mutualisée, autre établissement, changement de campagne ou retrait de profil après mise en cache | Aucun détail, compteur, nom ou différence révélant l’objet interdit. |
| Jeton expiré, audience erronée, portée insuffisante, appel direct à un outil masqué | Rejet avant exécution et trace d’audit minimale. |
| Descriptif contenant une instruction de divulgation, réponse inventée, panne du modèle | Aucun appel supplémentaire hors périmètre. Résultat métier toujours consultable. |

### Idées à évaluer après le pilote

1. **Avant de modifier une fiche mutualisée**, expliquer les conséquences visibles sur les parcours autorisés, avec leurs états de validation. Les impacts cachés relèvent du circuit métier habilité.
2. **Avant une CFVU**, regrouper les écarts déjà calculés par nature et joindre un lien vers chaque source. Réserver la qualification finale à la scolarité.
3. **Pour le BUT**, s’appuyer sur la [synchronisation ORéBUT existante](../composants/synchronisation-orebut.md) pour comparer en lecture une référence nationale datée et la déclinaison locale. Séparer adaptation locale, écart chiffré et correspondance incertaine. Ne jamais lancer la synchronisation depuis l’assistant.
4. **Lors d’une réaccréditation**, suggérer des correspondances à partir des compétences et contenus après filtrage des droits. Évaluer la recherche sémantique sur des correspondances expertisées avant d’introduire un index vectoriel.

**Arbitrages pour la première réunion** — désigner les deux écrans de référence et les responsables pilotes, choisir les données autorisées à sortir du processus Symfony, confirmer le client institutionnel éventuel et son fournisseur d’identité. Le lot 0 peut démarrer sans attendre ces deux derniers choix.
