# Story 33.38: « Forcer la résolution » ne tue plus une partie qui démarre normalement

**Status:** done
**Epic:** 33 - Nettoyage et standards
**Date:** 2027-01-01
**Origine :** diagnostic des sessions « Lancement bloqué : aucun retour de l'orchestrateur » (Bugsink API-4, sessions
`7d70b017` le 12/12, `a5462997` le 16/12, `e3cde20d` et `9e2848d5` le 20/12), fait le 2027-01-01 avec les logs de
l'orchestrateur et la base de prod (lecture seule).

## Story

En tant que joueur qui lance sa partie,
je veux que le bouton « Bloqué ? Forcer la résolution » n'échoue pas une partie qui est simplement en train de
démarrer,
afin de ne pas perdre mon lancement (et de ne pas laisser un serveur tourner pour rien) parce que j'ai cliqué trop
tôt.

## Constat

Pour les quatre sessions, l'orchestrateur a fait son travail : génération terminée, conteneurs démarrés, `session
running` 8 à 35 secondes après le `launch`. Côté API pourtant, la session est passée en `failed` **entre 1 et
25 secondes après le `launch`** (`session.last_activity_at` en base), avant que l'orchestrateur ait fini.

| Session | `launch` | GET qui tue la session | `session running` côté orchestrateur |
|---|---|---|---|
| `7d70b017` (12/12) | 14:57:22 | 14:57:23 | 14:57:37 |
| `a5462997` (16/12) | 20:18:11 | 20:18:15 | 20:18:28 |
| `e3cde20d` (20/12) | 06:18:26 | 06:18:37 | 06:18:41 |
| `9e2848d5` (20/12) | 16:39:34 | 16:39:59 | 16:40:08 |

- Le GET vient de l'API web (même adresse que le `launch`, que seul le web envoie après le webhook
  `session.generated`). Dans le web, seule la route `POST /api/v1/sessions/{id}/reconcile` appelle
  `getSessionInfo()` : c'est le bouton **« Bloqué ? Forcer la résolution »**, affiché dès l'écran « Démarrage en
  cours… » (`frontend/src/features/personal-runs/personal-run-detail-page.tsx`, statut `starting` et
  `restarting`). Le watchdog n'est pas en cause : son seuil `launching` est de 10 minutes.
- `SessionLifecycleManager::reconcilePending()`, cas `launching` : tout ce qui n'est pas `running` avec un port
  devient un crash. Or l'orchestrateur répond `launching` puis `starting` pendant un démarrage normal. Le cas
  `generating` a déjà la parade (story 17.35 : « toujours en génération côté orchestrateur » = `skipped`), pas le cas
  `launching`.
- Le 12/12, la même session a même reçu deux résolutions forcées : une pendant la génération (réconciliée en
  `generated`, donc lancée), puis une une seconde après le `launch`, qui l'a échouée.
- Conséquence en plus de l'échec affiché : le serveur AP a tourné une heure côté orchestrateur (jusqu'à
  `auto_shutdown`) pour une partie que le site disait échouée.

## Critères d'acceptation

1. **Démarrage en cours = rien à forcer.** Dans `reconcilePending()`, cas `launching` (et `restarting`, même
   logique) : si l'orchestrateur rapporte un état de démarrage en cours (`launching`, `starting`), la résolution
   renvoie `skipped` sans rien écrire, comme pour `generating` (story 17.35). `running` avec un port reste réconcilié
   en `running` ; une session inconnue de l'orchestrateur ou en échec chez lui reste un crash.
2. **Le watchdog garde le dernier mot.** Au-delà du seuil `launching` (10 min, `Session::STALE_THRESHOLDS`), un
   démarrage toujours « en cours » côté orchestrateur est traité comme bloqué : crash, comme aujourd'hui. Le
   `skipped` de l'AC 1 ne vaut que tant que la session n'a pas dépassé son seuil.
3. **Réponse lisible au joueur.** Quand la résolution forcée est `skipped`, la route répond 200 avec
   `action: "skipped"` (déjà le cas pour `generating`) et le front affiche « La partie démarre encore, patiente
   quelques secondes. » au lieu de ne rien dire.
4. **Bouton moins tentant.** Le bouton « Bloqué ? Forcer la résolution » n'apparaît qu'au bout de 2 minutes dans
   l'état `starting` / `restarting` (compté depuis le passage dans cet état, à partir d'une date fournie par l'API,
   pas de `Date.now()` au rendu).
5. **Pas d'autre changement.** Les cas `running`, `validating`, `generating` de `reconcilePending()` et le watchdog
   (`CleanupStaleSessionsHandler`) gardent leur comportement.

## Tâches

- [x] API : `reconcilePending()`, cas `launching` et `restarting` : brancher l'état orchestrateur en cours de
      démarrage sur `skipped` tant que `Session::isStale(now)` est faux (AC 1, 2).
- [x] Vérifier les valeurs d'état renvoyées par l'orchestrateur pendant un démarrage (`launching`, `starting` dans
      `orchestrateur/internal/service/service.go` et `session.go`) et ce que `RunnerGateway::getSessionInfo()` en
      garde.
- [x] Front : message pour `action: "skipped"` ; bouton affiché après 2 minutes, à partir de la date d'entrée dans
      l'état exposée par l'API (ajouter le champ si la vue du run ne l'a pas déjà) (AC 3, 4).
- [x] Tests : unitaires de `reconcilePending` (orchestrateur `starting` avant le seuil = `skipped` ; après le seuil
      = crash ; `running` = réconcilié ; inconnu = crash), fonctionnel de la route `reconcile`, jest du message et du
      délai du bouton.
- [x] Gates : `./scripts/gates.sh`.

### Review Findings

Relecture du 2027-01-01 (trois relecteurs : aveugle, cas limites, critères d'acceptation), corrigée dans la PR de
revue de la story.

- [x] [Review][Decision] Le bouton apparaît à 2 minutes, l'API ne force rien avant le seuil de la session (10 min en
      lancement, 5 en relance) : décision de Jean, garder 2 minutes et dire au joueur que la partie sera arrêtée
      automatiquement si elle reste bloquée [frontend/src/features/personal-runs/force-reconcile-button.tsx]
- [x] [Review][Patch] Un rafraîchissement en échec laissait le bouton désactivé pour toujours : `finally`, et un
      message [frontend/src/features/personal-runs/force-reconcile-button.tsx]
- [x] [Review][Patch] En `starting`, le run ne porte pas `lastActivityAt` : le délai part de `updatedAt`, et la clé
      du composant suit désormais cette même valeur (nouveau délai à chaque changement)
      [frontend/src/features/personal-runs/personal-run-detail-page.tsx]
- [x] [Review][Patch] Test manquant : relance encore en démarrage au-delà de son seuil, `forced_idle`
      [api/tests/Functional/ReconcilePendingSessionTest.php]
- [x] [Review][Defer] `NullRunnerGateway::$nextSessionInfo` est une propriété statique modifiable - deferred,
      pre-existing

## Dev Notes

- Le seuil et `isStale()` sont dans `Session` (domaine pur, l'horloge est passée en paramètre) ;
  `SessionLifecycleManager` a déjà l'horloge injectée.
- `forceReconcile()` appelle `reconcilePending()` : la règle s'applique au bouton comme au watchdog, seul le seuil
  les distingue.
- Pas de migration attendue, sauf si la date d'entrée dans l'état n'est pas exposée : `last_activity_at` est posé à
  chaque transition et peut servir.

### Références

- `api/src/Sessions/Application/Service/SessionLifecycleManager.php` : `forceReconcile` (L547), `reconcilePending`
  (L601-L660).
- `api/src/Sessions/Domain/Entity/Session.php` : `STALE_THRESHOLDS`, `isStale()`.
- `api/src/Sessions/Presentation/Controller/SessionRestartController.php::reconcile`.
- `frontend/src/features/personal-runs/personal-run-detail-page.tsx` (`handleForceReconcile`, boutons des états
  `starting` et `restarting`).
- Story 17.35 (génération longue, même parade pour `generating`).

## Dev Agent Record

### Agent Model Used

Claude Opus 5.5

### Debug Log References

- Orchestrateur (`internal/db/session.go`, `internal/service/service.go`) : pendant un démarrage normal, l'état passe
  par `launching` (ports réservés) puis `starting` (conteneur créé) avant `running`.

### Completion Notes List

- `SessionLifecycleManager::isStillStarting()` : orchestrateur en `launching` ou `starting` et session sous son seuil
  (`Session::isStale`) = `skipped`, dans les cas `launching` et `restarting` de `reconcilePending()`. Au-delà du
  seuil, comportement inchangé (crash / idle), donc le watchdog garde le dernier mot.
- Front : le bouton est sorti dans `ForceReconcileButton`, affiché 2 minutes après la dernière transition de la
  session (`lastActivityAt` du run, qui est celui de la session ; repli sur `updatedAt`). Le délai est calculé dans
  un effet, jamais au rendu. `action: "skipped"` affiche « La partie démarre encore, patiente quelques secondes. ».
  L'appel passe par `forceReconcileSession()` dans `personal-runs-api.ts` au lieu d'un `apiFetch` dans la page.
- Pas de migration ni de nouveau champ d'API : `lastActivityAt` est posé à chaque transition.

### File List

- `api/src/Sessions/Application/Service/SessionLifecycleManager.php`
- `api/tests/Functional/ReconcilePendingSessionTest.php`
- `frontend/src/features/personal-runs/force-reconcile-button.tsx` (nouveau)
- `frontend/src/features/personal-runs/force-reconcile-button.test.tsx` (nouveau)
- `frontend/src/features/personal-runs/personal-runs-api.ts`
- `frontend/src/features/personal-runs/personal-run-detail-page.tsx`
