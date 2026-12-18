# Clés API personnelles et suivi des usages

À mettre à jour si : PersonalKeys, PersonalKeyHandler, PersonalKeyController, configuration de sécurité, migration PAT ou seuils évoluent.

## Mise en service

1. Appliquer la migration Doctrine Version20261218101500 sur MariaDB/MySQL avant ouverture du trafic. Les tables pat_policy, pat_key et pat_usage sont gérées en DBAL et exclues du diff ORM. Vérifier la clé étrangère vers user.id sur la base cible.
2. Planifier chaque heure `php bin/console app:cles:purger`. Les compteurs couvrent 1 440 minutes UTC, leur suppression physique dépend de ce déclenchement. Les métadonnées des clés révoquées restent disponibles. Définir leur durée de conservation avant généralisation.
3. Servir uniquement sur HTTPS, sans profiler ni journal de corps ou d’en-tête Authorization. Limiter les requêtes en amont sur /private/v1/key, y compris les identifiants invalides. La limite applicative par clé ne protège pas la base des requêtes anonymes.
4. Dans Administration > Clés API et suivi des usages, activer explicitement l’établissement pilote. La suspension bloque les vérifications et nouvelles créations. La réactivation rétablit les clés encore valides. Une révocation est définitive.

## Recette

- En session active hors impersonation, Mes informations > Mes clés d’accès API. Créer une clé pour 7, 30 ou 90 jours, cinq maximum par utilisateur et établissement. Copier le secret une seule fois dans un gestionnaire de secrets. Seule son empreinte SHA-256 est stockée.
- GET /private/v1/key avec Authorization Bearer et la clé. Attendre 200 et key:check. Sans clé même avec cookie, avec clé inconnue, expirée, révoquée, compte désactivé ou établissement changé, attendre 401. Le pare-feu est stateless et ne relaie aucun rôle du propriétaire. Ne pas étendre son motif à une route métier.
- Faire 31 appels dans une minute calendaire avec une clé valide. Le dernier doit répondre 429. Les tentatives comprennent succès, refus et limitations. Le pic correspond au maximum sur une minute. Les refus sur des clés reconnues mais invalides sont attribués à ces clés. Les autres sont comptés globalement sans IP, nom ni jeton.
- Vérifier le classement par limitations puis refus. Le signal « À vérifier » apparaît dès une limitation ou cinq refus cumulés sur 24 h. Une clé expirée encore configurée peut expliquer ces refus. Vérifier avec le propriétaire, révoquer si nécessaire et mettre à jour le client. Aucune sanction automatique ni alerte par courriel.
- Vérifier qu’un autre utilisateur ne peut pas révoquer la clé, qu’un administrateur d’un autre établissement ne peut pas la gérer et que les actions sans CSRF échouent. Vérifier également l’absence de secret après navigation Turbo et dans les journaux.
- Exécuter les tests Unit/Service/PersonalKeysTest et tester les requêtes concurrentes sur MariaDB. Au retour arrière, suspendre, retirer le code puis conserver les tables pour audit. Le down détruit les données.

## Limites du pilote

Le suivi porte uniquement sur la vérification des clés. Les appels IA intégrés, exports publics et sessions web sont indépendants. Aucun serveur MCP ni accès pédagogique n’est activé. Avant toute lecture métier, définir des portées explicites pour de nouvelles clés, réévaluer les droits du propriétaire, la campagne et les objets à chaque appel et ventiler les compteurs par outil. Ne jamais élargir les clés key:check existantes.
