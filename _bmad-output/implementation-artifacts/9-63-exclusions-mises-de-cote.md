# Story 9.63: Les emplacements exclus à la génération sont mis de côté d'office

**Status:** review
**Epic:** 9 - Sessions et génération
**Date:** 2027-01-01
**Origine :** phase 2 de la story 9.62 (proposition d'un membre sur le Discord, 2026-12-15). La 9.62 laisse le
joueur mettre de côté ses checks à la main ; celle-ci le fait d'office pour les emplacements que la génération a
déjà exclus.

## Story

En tant que joueur,
je veux que les emplacements exclus de ma génération (`exclude_locations` de mon YAML, y compris ses groupes)
apparaissent d'emblée dans « Mis de côté »,
afin de ne pas avoir à les retirer un par un alors que je les ai déjà écartés dans mon fichier.

## Contexte

- Un emplacement exclu ne reçoit que du remplissage : ni progression, ni objet utile. Le joueur qui l'a exclu ne
  compte pas le faire, mais la page du slot et la grille le comptent comme un check à faire.
- Le YAML part tel quel au générateur (story 9.61) et l'API ne l'interprète pas. Lire `exclude_locations` côté API ne
  suffit pas : un joueur peut y mettre un **groupe** d'emplacements, qui ne se résout qu'avec l'apworld.
- **Le suivi connaît déjà les exclusions.** `archipelago/reachable.py` reconstruit le monde du joueur (chemin exact :
  tout le multiworld avec la seed du spoiler ; repli : le joueur seul) et applique `exclusion_rules(...,
  options.exclude_locations.value)` dans les deux chemins (`build_exact_multiworld` L501, `build_multiworld` L733).
  Chaque emplacement du joueur porte donc son `progress_type`, `LocationProgressType.EXCLUDED` compris, groupes
  résolus.
- **Le bridge relaie le résultat sans le filtrer** : `bridge/core/loops.py::_push_reachable_to_api` poste le dict
  rendu par `reachable.py` tel quel sur `POST /api/v1/internal/sessions/{id}/slots/{slot}/reachable-push`. Un champ
  de plus arrive donc à l'API sans toucher au bridge.
- Conséquence : **deux dépôts seulement**, l'image archipelago (`ArchiLAN-dev/archilan-archipelago`) et ce dépôt.
  Pas d'orchestrateur, pas de bridge, pas de changement du script de génération.

## Critères d'acceptation

1. **Export par le suivi (image archipelago).** Le résultat de `_SlotTracker.compute()` gagne un champ
   `excluded_locations` : la liste `[{ "id": int, "name": str }]` des emplacements **du joueur** (adresse entière,
   pas d'événement) dont `progress_type` vaut `EXCLUDED`, dans les deux chemins (exact et repli). Calculé une fois à
   la construction du tracker (il ne dépend pas de l'état de la partie), renvoyé à chaque calcul. Liste vide si rien
   n'est exclu. Le champ est toujours présent dans une image qui le connaît.
2. **Ce qui compte comme exclu.** Tout emplacement `EXCLUDED` après génération, qu'il vienne du YAML du joueur ou
   d'une règle du world (certains worlds excluent des emplacements selon leurs options). Dans les deux cas il ne
   porte que du remplissage, la mise de côté a le même sens.
3. **Mise de côté d'office (API), une seule fois par slot.** À la réception d'un push qui contient la clé
   `excluded_locations`, si ce slot n'a encore jamais été amorcé, l'API crée une ligne `SetAsideCheck` pour chaque
   emplacement exclu **pas encore fait** (absent de `reachable_checked` et `checked_unreachable`), puis note le slot
   comme amorcé. Les pushes suivants ne recréent rien : un check exclu que le joueur a repris (« Reprendre ») reste
   repris. Une liste vide amorce aussi le slot.
4. **Image ancienne.** Un push **sans** la clé `excluded_locations` (session lancée avec une image d'avant cette
   story) ne crée rien et n'amorce pas le slot : si la session est relancée plus tard sur une image récente, le
   premier push complet fera l'amorçage.
5. **Origine visible.** Une ligne créée d'office se distingue d'une ligne posée par un joueur : dans la section « Mis
   de côté (N) », elle porte la mention « exclu à la génération ». Le bouton « Reprendre » marche pareil.
6. **Aucun autre effet.** Le BK (`reachable_now`, `SlotBlockRule`), le Passeur, les compteurs de la grille (qui
   comptent déjà les mis de côté de la 9.62) et l'élagage des checks faits (`PruneDoneSetAsideChecks`) ne changent
   pas. Les runs hebdo restent hors périmètre (pas de `SessionSlot`).
7. **Robustesse.** Une entrée mal formée (id non entier ou négatif, nom vide ou trop long) est ignorée sans faire
   échouer le push ; l'amorçage ne doit jamais empêcher l'enregistrement du snapshot public ni l'élagage, et une
   erreur d'amorçage se journalise en WARNING.

## Tâches

### Image archipelago (dépôt satellite, PR à part)

- [x] `reachable.py` : dans `_SlotTracker.__init__`, calculer la liste des emplacements `EXCLUDED` du joueur
      (`mw.get_locations(player_id)`, adresse entière) ; l'ajouter au dict de `compute()` sous
      `excluded_locations`, triée par nom (AC 1, 2).
- [x] Tests (`archipelago/tests/`) : un YAML avec `exclude_locations` par nom et par groupe, chemin repli et chemin
      exact ; un YAML sans exclusion rend une liste vide. S'appuyer sur les bancs existants du suivi.
- [ ] Bump de l'image (tag) et note de version du dépôt satellite : après fusion de archilan-archipelago#66, avec l'accord de Jean.

### API (ce dépôt)

- [x] Migration : `session_set_aside_check.set_aside_by` devient nullable et gagne une colonne `origin`
      (`VARCHAR(16) NOT NULL DEFAULT 'player'`, valeurs `player` / `excluded`) ; nouvelle table
      `session_set_aside_seed (session_id VARCHAR(64), slot_index INT, seeded_at TIMESTAMPTZ, PK (session_id,
      slot_index))`. Nouvelle migration, ne pas retoucher `Version20261222100000` (AC 3, 5).
- [x] Domaine : `SetAsideCheck::createExcluded(sessionId, slotIndex, locationId, locationName, now)` (origine
      `excluded`, pas d'auteur) à côté de `create()` ; getter `getOrigin()`. Entité `SetAsideSeed` + repository.
- [x] Application : commande `SeedExcludedSetAsideChecks::seed(sessionId, slotIndex, array $payload)` : clé absente
      = rien ; slot déjà amorcé = rien ; sinon crée les lignes manquantes pour les exclus non faits, puis l'amorce
      (une unité de travail). Entrées mal formées ignorées (AC 3, 4, 7).
- [x] `ReachablePushController` : appeler l'amorçage après `publicSnapshots->record` et avant
      `pruneSetAside->prune`, dans un `try/catch` qui journalise en WARNING (AC 7). Attention AC-P4 : le contrôleur
      appelle déjà deux services ; regrouper l'enregistrement, l'amorçage et l'élagage dans un service applicatif
      unique si le validateur DDD l'exige.
- [x] `SetAsideChecksQuery::forSlot` renvoie aussi `origin` ; la route `GET .../set-aside-checks` l'expose.
- [x] Front : `set-aside-api.ts` lit `origin` (par défaut `player`) ; `CheckListPanel` affiche « exclu à la
      génération » sur une ligne d'origine `excluded` dans la section repliée (AC 5).
- [x] Tests : unitaires de la commande (clé absente, déjà amorcé, exclus déjà faits, entrée mal formée, liste vide) ;
      fonctionnel via `reachable-push` (amorçage puis reprise par le joueur, second push sans recréation) ; jest pour
      la mention.
- [x] Gates : `./scripts/gates.sh`.

### Review Findings

Relecture du 2027-01-01 (trois relecteurs : aveugle, cas limites, critères d'acceptation), corrigée dans la PR de
revue de la story et sur archilan-archipelago#66. La story reste en revue jusqu'au tag de l'image.

- [x] [Review][Patch] Deux pushs simultanés du même slot (ou un joueur qui met de côté un de ces checks au même
      moment) violaient une clé au flush : l'EntityManager se fermait, l'élagage suivant échouait et le push
      répondait 500. Amorçage en `INSERT ... ON CONFLICT DO NOTHING` dans une transaction, la ligne du slot sert de
      verrou ; l'élagage passe avant l'amorçage
      [api/src/Sessions/Infrastructure/Doctrine/DoctrineSetAsideCheckRepository.php, ReachablePushRecorder.php]
- [x] [Review][Patch] Un nom trop long pour la colonne était ignoré sans trace : journalisé
      (`sessions.set_aside.excluded_skipped`) [api/src/Sessions/Application/Command/SeedExcludedSetAsideChecks.php]
- [x] [Review][Patch] Un emplacement exclu peut porter un objet de progression ou utile qu'un world y verrouille
      lui-même : l'image ne liste plus que les exclus qui portent un objet de remplissage ou un piège, d'après le
      placement de la seed. Cela limite aussi l'effet d'une liste du chemin de repli, figée au premier push
      [archipelago/reachable.py]
- [x] [Review][Defer] Une session arrêtée puis régénérée sous le même id garde ses mises de côté et son amorçage -
      deferred, pre-existing (même comportement pour les mises de côté du joueur en 9.62)
- [x] [Review][Defer] Une session hebdo reçoit aussi des lignes d'amorçage inutiles - deferred, pre-existing
      (l'élagage de la 9.62 fait de même, impact nul)
- [x] [Review][Defer] Les tests de l'image ne passent pas par un vrai YAML - deferred, règle du dépôt satellite
      (Archipelago absent hors image)

## Dev Notes

- Ordre de déploiement : **l'API d'abord** (elle ignore un champ absent, AC 4), l'image ensuite. Une session
  existante garde l'image de son lancement : ses exclusions n'apparaîtront qu'après une relance sur la nouvelle image.
- Un emplacement exclu et déjà fait n'est jamais créé (il serait aussitôt élagué par `PruneDoneSetAsideChecks`).
- `SetAsideCheck::create()` garde ses règles (id positif, nom de 1 à 200 caractères après trim) : les réutiliser pour
  `createExcluded()`, et rattraper la `DomainException` d'une entrée invalide dans la commande.
- L'amorçage utilise l'horloge injectée (`ClockInterface`), pas `new \DateTimeImmutable()`.
- Identifiants d'emplacement : BIGINT, `int|string` côté PHP comme dans la 9.62 (un id AP dépasse 2^31).
- Lecture d'un push : le payload est déjà décodé dans le contrôleur (`$payload`), même forme que pour l'élagage.

### Références

- `archipelago/reachable.py` : `build_exact_multiworld` (L443-L519, exclusions L501), `build_multiworld`
  (L653-L745, exclusions L733), `_SlotTracker.compute` (L859-L990).
- `bridge/core/loops.py::_push_reachable_to_api` (relais tel quel).
- `api/src/Sessions/Presentation/Controller/ReachablePushController.php` (L58-L60).
- `api/src/Sessions/Domain/Entity/SetAsideCheck.php`, `api/src/Sessions/Application/Command/PruneDoneSetAsideChecks.php`,
  `api/src/Sessions/Application/Query/SetAsideChecksQuery.php`, `api/migrations/Version20261222100000.php`.
- `frontend/src/features/reachability/set-aside-api.ts`, `check-panels.tsx` (`CheckListPanel`).
- Story 9.62 (`9-62-checks-mis-de-cote.md`), story 9.61 (YAML envoyé tel quel), mémoire « suivi exact ».

## Dev Agent Record

### Agent Model Used

Claude Opus 5.5

### Debug Log References

- Les tests de l'image n'importent pas Archipelago (compilation de morceaux de `reachable.py` par `ast`, modules
  bouchonnés) : l'extraction est une fonction pure de module, `_excluded_locations`, testée ainsi. Le banc de
  `test_item_names_by_game.py` compile désormais aussi cette fonction, appelée par le constructeur du tracker.

### Completion Notes List

- Image (archilan-archipelago#66) : `_excluded_locations(locations, id_to_name, seed_ids)` garde les emplacements
  `EXCLUDED` à adresse entière **présents dans la seed** (`arch_locs`), nommés comme dans le datapackage (repli sur
  le nom du world), triés par nom ; calculé dans `_SlotTracker.__init__`, renvoyé par `compute()`.
- API : `SeedExcludedSetAsideChecks` (clé absente = rien ; slot amorcé = rien ; sinon crée les exclus ni faits ni
  déjà mis de côté par le joueur, puis amorce, en une seule écriture via `SetAsideCheckRepositoryInterface::seed`).
  Les entrées mal formées sont ignorées (`DomainException` de `createExcluded` rattrapée).
- AC-P4 : le contrôleur du push appelle un seul service, `ReachablePushRecorder` (snapshot public, amorçage dans un
  `try/catch` qui journalise `sessions.set_aside.seed_failed` en WARNING, élagage).
- Le calcul des checks faits est partagé entre l'élagage et l'amorçage (`Application/Support/DoneLocationIds`).
- Un check déjà mis de côté par le joueur garde son origine `player`.
- `excluded_locations` ne contient ni objet ni destinataire : rien à retirer dans les vues joueur de Mercure.

### File List

Image (archilan-archipelago) : `reachable.py`, `tests/test_excluded_locations.py` (nouveau),
`tests/test_item_names_by_game.py`.

API :
- `api/migrations/Version20270101100000.php` (nouveau)
- `api/src/Sessions/Domain/Entity/SetAsideCheck.php`, `SetAsideSeed.php` (nouveau)
- `api/src/Sessions/Domain/Repository/SetAsideCheckRepositoryInterface.php`
- `api/src/Sessions/Infrastructure/Doctrine/DoctrineSetAsideCheckRepository.php`
- `api/src/Sessions/Application/Command/SeedExcludedSetAsideChecks.php` (nouveau), `PruneDoneSetAsideChecks.php`
- `api/src/Sessions/Application/Service/ReachablePushRecorder.php` (nouveau)
- `api/src/Sessions/Application/Support/DoneLocationIds.php` (nouveau)
- `api/src/Sessions/Application/Query/SetAsideChecksQuery.php`
- `api/src/Sessions/Presentation/Controller/ReachablePushController.php`
- `api/tests/Functional/SetAsideCheckTest.php`, `api/tests/Unit/Sessions/SetAsideCheckTest.php`,
  `SeedExcludedSetAsideChecksTest.php` (nouveau), `ReachablePushRecorderTest.php` (nouveau)

Front :
- `frontend/src/features/reachability/set-aside-api.ts`, `use-set-aside-checks.ts`, `check-panels.tsx`,
  `check-row.tsx`, `set-aside.test.tsx`
- `frontend/src/features/admin/admin-slot-reachability-page.tsx`,
  `frontend/src/features/personal-runs/personal-run-slot-detail-page.tsx`
