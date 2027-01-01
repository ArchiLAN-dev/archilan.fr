# Story 33.35: Robustesse des appels sortants et bruit de Bugsink

**Status:** review
**Epic:** 33 - Nettoyage et standards
**Date:** 2026-12-19
**Origine :** passes Bugsink du 2026-12-13 et du 2026-12-19 (v1.3.3). Sur 9 problèmes ouverts, 3 sont de vrais
défauts (API-3, API-5, API-13/14), les autres sont du bruit qui remonte en ERROR ou CRITICAL et masque les vrais
incidents.

## Story

En tant qu'administrateur d'ArchiLAN,
je veux que l'API tienne face à un service lent, un gros fichier ou une réponse attendue d'un tiers, et que Bugsink
ne remonte que ce qui demande une action,
afin qu'une alerte Bugsink veuille toujours dire « il y a quelque chose à corriger ».

## Contexte (constaté dans Bugsink)

| Problème | Symptôme | Cause |
|---|---|---|
| API-3 (régression, 2026-12-18) | `OutOfMemoryError` 128 Mo sur `POST /admin/games/{id}/apworld-from-github` | `ApworldVersionChecker::downloadAsset()` renvoie tout l'asset en chaîne (`getContent()`), puis la chaîne traverse `AdminGameLibrary::importFromGithub()` -> `configureApworld()` -> `submitCandidate->submit()` ; plusieurs copies d'un apworld de quelques dizaines de Mo suffisent à dépasser `memory_limit` |
| API-5 (régression, 2026-12-18) | `MaxExecutionTimeError` 30 s sur `GET /admin/games/{id}` et `GET /runs/{id}/participants/me/game-selection` | `RunnerGateway::fetchApworldPreflights()` appelle `apworlds()->list()` de l'orchestrateur ; le client `archilan.orchestrateur_client` (`config/services.yaml`) reçoit le `@http_client` par défaut, sans `timeout` ni `max_duration`. Le `catch` qui renvoie `[]` n'est jamais atteint : PHP coupe avant |
| API-13 / API-14 (2026-12-17) | `ConflictException: already_in_progress` dans `ResumeRunJobHandler`, 3 retries puis CRITICAL et rangement en échec | deux demandes de reprise à une minute d'écart ; l'orchestrateur relance déjà la session et répond 409. Rien n'est à refaire |
| API-15 / API-16 (2026-12-18) | `discord_bot.role_sync_failed` x24 et `SyncDiscordRoleMessage` en échec : 403 au retrait d'un rôle | le bot n'a pas le droit sur ce membre (rôle au-dessus du sien, ou propriétaire du serveur). Un 403 est définitif, il est pourtant réessayé 3 fois |
| API-4 (en partie) | `session.crash.failed` en ERROR pour une génération refusée par les fichiers des joueurs (option hors bornes, YAML invalide, apworld qui plante dans `generate_early`) | erreur de contenu, déjà montrée au joueur et à l'organisateur ; pas une erreur de l'application |
| API-7 (en partie) | `archilan_mailer.send_failed` en ERROR pour une adresse refusée définitivement (`556 ... nullMX`, domaine `gmail.fr`) | faute de frappe à l'inscription ; les 4xx sont déjà réessayés depuis v1.1.4 |
| API-12 | `personal_run.launch.not_found` en ERROR | partie supprimée entre l'envoi du job et son traitement (ou son retry) ; le handler abandonne déjà proprement |
| FRONT-1 | `InvariantError: Expected RSC response, got text/plain` sur `POST /api?_cb=...` | scanner qui envoie un faux identifiant de Server Action (breadcrumb « failed-to-find-server-action ») ; Next 16.4.6 n'est pas exposé |

Hors périmètre : les sessions restées en `launching` (« Lancement bloqué : aucun retour de l'orchestrateur »,
sessions `7d70b017...` et `a5462997...`). Leur cause est côté orchestrateur et reste à diagnostiquer avec ses logs ;
ce cas garde son niveau ERROR.

## Critères d'acceptation

1. **Import d'un apworld sans débordement mémoire (API-3).** Revu au dev, après mesure : le débordement ne vient
   pas du téléchargement mais de l'**envoi à l'orchestrateur**. Le client l'envoie déjà en flux, mais
   `FormDataPart::bodyToIterable()` livre l'apworld en un seul morceau, et `CurlHttpClient::readRequestBody()` en
   recopie le reste (`substr`) à chaque lecture de 16 Ko. Le corps itérable d'une requête vers l'orchestrateur est
   donc redécoupé en morceaux de 64 Ko avant curl, par un décorateur HTTP côté Infrastructure (sans toucher au
   paquet `archilan/orchestrateur-client`). Cela vaut pour tous les envois d'apworld, l'upload manuel et les mises
   à jour automatiques compris. Une taille maximale (80 Mo) est appliquée au téléchargement depuis GitHub, avec un
   message clair au-delà. Mesure avec un vrai curl, un apworld de 40 Mo et `memory_limit=128M` : pic de 126 Mo
   avant, 46 Mo après.
2. **Timeout des lectures orchestrateur (API-5).** Les lectures « au mieux » qu'une page attend et qui ont déjà un
   repli (`fetchApworldPreflights`, `fetchRuntime`) passent par un second client, `archilan.orchestrateur_read_client`
   (`timeout: 5`, `max_duration: 8`). Les appels longs par nature (upload, génération, preflight, lancement) gardent
   le client principal. `getSessionInfo` reste sur le client principal : un `null` sur timeout ferait passer une
   session en échec au reconcile. Quand l'orchestrateur ne répond pas, `fetchApworldPreflights()` renvoie `[]` avec
   son warning existant. Test : un client simulé qui expire donne `[]` et `null`, pas d'exception.
3. **Reprise déjà en cours = succès (API-13/14).** Dans `ResumeRunJobHandler`, une `ConflictException` dont le code
   est `already_in_progress` est journalisée en `info` (`runner.resume_job.already_in_progress`) et le job se termine
   sans exception ni retry. Toute autre erreur garde le comportement actuel. Test unitaire des deux cas.
4. **403 Discord définitif (API-15/16).** `DiscordBotClient` distingue un refus définitif (401, 403, 404 membre ou
   rôle inconnu) d'une erreur passagère (429, 5xx, réseau). Sur un refus définitif, `SyncDiscordRoleMessageHandler`
   enregistre l'échec (`markDiscordSyncFailure`, inchangé), journalise en `warning` avec le statut et le rôle, et
   lève une `UnrecoverableMessageHandlingException` (ou ne relève pas) pour qu'il n'y ait aucun retry. Les erreurs
   passagères gardent les retries et le niveau `error`. Tests des deux familles.
5. **Niveaux de log ajustés.** Passent en `warning` (donc hors Bugsink, qui ne reçoit que `error` et plus) :
   - `session.crash.failed` quand `GenerationFailureParser` attribue l'échec aux fichiers des joueurs ou à un monde
     précis (findings de type joueur/slot, `Encountered N error(s) in player files`, exception levée dans un world
     avec `slot`/`world` dans le sentinel `###ARCHILAN-FAILURE###`). Les autres causes (lancement bloqué,
     génération bloquée, échec sans finding) restent en `error`. Le message de log et son contexte ne changent
     pas, seul le niveau change ;
   - `archilan_mailer.send_failed` quand le serveur SMTP refuse l'adresse du destinataire elle-même : réponse 5xx
     portant un code étendu d'adressage `5.1.x` (RFC 3463 : boîte ou domaine inexistant, domaine sans courrier
     `5.1.10`). Un 55x seul ne suffit pas, un filtre anti-spam répond aussi en 550/554 (`5.7.x`) et celui-là peut
     nous concerner. Les autres échecs définitifs restent en `error` ;
   - `personal_run.launch.not_found`.
6. **Front : scanner de Server Actions ignoré (FRONT-1).** `frontend/src/lib/error-reporting.ts` écarte l'erreur
   `Expected RSC response, got text/plain` quand l'événement porte la trace d'une Server Action introuvable
   (breadcrumb « failed-to-find-server-action » ou « Server Reference ID did not match »). Le filtre est ancré :
   la même `InvariantError` sans cette trace remonte toujours. Test dans `error-reporting.test.ts`.
7. **Aucun autre changement de comportement** visible par un utilisateur, en dehors de l'import GitHub d'un gros
   apworld qui aboutit (ou échoue avec un message) au lieu d'une 500.
8. Gates vertes (`composer gates`, `pnpm gates`).

## Tâches

- [x] Corps d'upload redécoupé avant curl, taille maximale au téléchargement GitHub (AC 1)
- [x] Mesurer la mémoire de l'envoi avec un vrai curl, avant et après (AC 1)
- [x] Client borné pour les lectures au mieux de l'orchestrateur (AC 2)
- [x] `ResumeRunJobHandler` : 409 `already_in_progress` en info, sans retry (AC 3)
- [x] `DiscordBotClient` + `SyncDiscordRoleMessageHandler` : refus définitif sans retry (AC 4)
- [x] Niveaux de log : génération par les fichiers joueurs, refus d'adresse SMTP, `launch.not_found` (AC 5)
- [x] Front : filtre du scanner de Server Actions (AC 6)
- [x] Tests, gates (AC 8)
- [ ] Après déploiement : résoudre dans Bugsink API-3, API-5, API-12, API-13, API-14, API-15, API-16, FRONT-1
      (et API-4 / API-7 si plus aucune occurrence légitime n'y arrive)

### Review Findings

Relecture du 2027-01-02. La story reste en review tant que la tâche Bugsink d'après déploiement n'est pas faite.

- [x] [Review][Patch] Un refus définitif sur un rôle Discord arrêtait la synchro de l'autre rôle, sans nouvel essai :
  chaque rôle est traité à part [api/src/Identity/Application/Handler/SyncDiscordRoleMessageHandler.php]
- [x] [Review][Patch] Le warning de refus ne portait pas le rôle (AC 4) [SyncDiscordRoleMessageHandler.php]
- [x] [Review][Patch] Un jeton refusé (401) ou un rôle ou serveur inconnu (404 10011 / 10004) passait en warning : c'est
  notre configuration, ils restent des erreurs ; seul le 404 Unknown Member (10007) est un refus côté membre
  [api/src/Identity/Infrastructure/Http/DiscordBotClient.php]
- [x] [Review][Patch] `5.1.7` / `5.1.8` (expéditeur) et un `5.1.x` dans une IP passaient en warning
  [api/src/Communications/Application/Service/ArchilanMailer.php]
- [x] [Review][Patch] Le test du client de lecture ne pouvait pas échouer (le `fail()` était avalé par le repli)
  [api/tests/Unit/Sessions/RunnerGatewayImageTest.php]
- [x] [Review][Patch] (Décision) Le client court servait aussi aux tâches de fond, qui lisaient « aucun apworld » après
  8 s : elles repassent sur le client principal, seules les pages passent `forPage: true`
  [api/src/Sessions/Application/Port/RunnerGatewayInterface.php]
- [x] [Review][Patch] Un morceau de corps qui n'est pas une chaîne était jeté sans erreur (envoi tronqué)
  [api/src/Shared/Infrastructure/Http/ChunkedRequestBodyHttpClient.php]
- [x] [Review][Patch] Le refus « fichier trop lourd » remontait en erreur dans Bugsink (`github.download_failed`) :
  `ApworldTooLargeException`, journalisée en warning [api/src/CatalogSync/Application/Service/ApworldVersionChecker.php]
- [x] [Review][Defer] Marge du plafond de 80 Mo face à un worker de 128 Mo, et taille décompressée (gzip) non comptée - deferred
- [x] [Review][Defer] Une sentinelle qui nomme un monde sans slot reste en erreur (AC 5 plus large que le code) - deferred

## Notes de dev

- **Fichiers concernés :**
  - `api/src/CatalogSync/Application/Service/ApworldVersionChecker.php` (`downloadAsset`, ligne ~185)
  - `api/src/GameSelection/Application/Service/AdminGameLibrary.php` (`importFromGithub` ~ligne 958,
    `configureApworld` ligne 904)
  - le service derrière `$this->submitCandidate` (soumission d'un candidat apworld) et ce qu'il fait des octets
    (empreinte sha256, MinIO, envoi à l'orchestrateur) : c'est là que se jouent les copies en mémoire
  - `api/config/services.yaml` : `archilan.orchestrateur_client` (passe `@http_client` brut ; le bridge a déjà son
    `archi_bridge.http_client` avec `timeout: 5`, même modèle)
  - `api/src/Sessions/Infrastructure/Http/RunnerGateway.php` (`fetchApworldPreflights` ~ligne 277,
    `relaunchFromSave` ~ligne 540)
  - `api/src/Sessions/Application/Handler/ResumeRunJobHandler.php` (passe par le trait `LogsHandlerErrors`, qui
    journalise puis relève : le 409 doit être intercepté avant)
  - `api/src/Identity/Infrastructure/Http/DiscordBotClient.php` (`assertNoContent` lève une `RuntimeException`
    générique sans le statut exploitable) et `api/src/Identity/Application/Handler/SyncDiscordRoleMessageHandler.php`
  - `api/src/Sessions/Application/Service/SessionLifecycleManager.php` (`recordCrash`, log ligne ~306 ; le rapport
    `GenerationFailureParser` est déjà calculé juste au-dessus)
  - `api/src/Communications/Application/Service/ArchilanMailer.php` (`isTransient` traite déjà les 4xx ; ajouter la
    distinction 55x pour le niveau)
  - `api/src/PersonalRuns/Application/Handler/LaunchPersonalRunJobHandler.php` (ligne ~55)
  - `frontend/src/lib/error-reporting.ts` (`IGNORED_ERRORS` / `beforeSend`) et son test
- **Couches :** la distinction « refus définitif » Discord est une exception typée définie côté Application (port
  `DiscordBotClientInterface`), levée par l'Infrastructure. Pas de dépendance de l'Application vers Symfony HttpClient.
  `UnrecoverableMessageHandlingException` est une classe Messenger et n'est utilisée nulle part dans `api/src`
  (vérifié le 2026-12-19) : la faire lever par un handler Application serait un précédent. Préférer une exception
  du projet qui implémente `UnrecoverableExceptionInterface`, et vérifier que `app:architecture:ddd` l'accepte.
- **Messenger :** retries par transport (`run_server` et `async` : `max_retries: 3`). Une exception qui implémente
  `UnrecoverableExceptionInterface` saute les retries.
- **Bugsink :** seuls les logs `error` et plus remontent (handlers Monolog `ExceptionToSentryIssueHandler` /
  `LogToSentryIssueHandler`, `when@prod`). Un passage en `warning` sort donc l'événement de Bugsink tout en le
  gardant dans les logs JSON.
- **Ne pas** traiter ici les sessions bloquées en `launching` (voir Contexte).
- Lecture des événements : mémoire « Bugsink - accès API ».

## Notes d'implémentation (2026-12-19)

- **AC 1** : `App\Shared\Infrastructure\Http\ChunkedRequestBodyHttpClient` (décorateur `DecoratorTrait`) devant
  `archilan.orchestrateur_client`. Un corps `string` ou un tableau de champs n'est pas touché, seul un itérable est
  redécoupé. Le fichier temporaire prévu au départ n'apportait rien : le client prend une chaîne, et le contenu
  d'une réponse Symfony est déjà tamponné dans `php://temp` (sur disque au-delà de 2 Mo). Taille maximale :
  `ApworldVersionChecker::MAX_ASSET_BYTES` (80 Mo), vérifiée par `on_progress` sur la taille annoncée et reçue.
- **AC 2** : `RunnerGateway` prend un troisième argument optionnel `$readClient` (par défaut le client principal,
  donc les tests existants ne changent pas).
- **AC 3** : `RunnerGatewayInterface::relaunchFromSave()` renvoie un `bool` (`false` = relance déjà en cours) :
  l'exception du paquet client reste dans l'Infrastructure.
- **AC 4** : `App\Identity\Application\Exception\DiscordRequestRefusedException` (401, 403, 404), levée par
  `DiscordBotClient`. Le handler l'attrape sans la relever : pas d'exception Messenger dans l'Application.
- **AC 5** : niveau choisi par `LoggerInterface::log()`. Pour une génération, « la faute à un slot » = au moins un
  finding de `GenerationFailureParser` porte un `slotName`. Les handlers d'adhésion
  (`membership.*_notification_send_failed`) journalisent encore en `error` quand l'envoi échoue, y compris pour une
  adresse refusée : laissé tel quel, hors du périmètre constaté dans Bugsink.
