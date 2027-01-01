# Story 9.62: mettre des checks de côté

**Status:** done
**Epic:** 9 - Sessions Archipelago (suivi des checks)
**Date:** 2026-12-21
**Origine :** proposition d'un membre sur le Discord, le 2026-12-15. Phase 1 seulement, la phase 2 est décrite en
fin de story.

## Story

En tant que joueur d'une partie (event ou partie perso),
je veux mettre de côté des checks de mon slot que je ne ferai pas,
afin que les autres voient que mes checks accessibles restants sont un choix, et non des checks oubliés.

## Contexte

- Cas d'usage : un joueur voit en jeu, par exemple dans une boutique, que certains checks ne donnent que du
  remplissage. Il ne les fera pas. Aujourd'hui la grille de progression affiche « 12 checks accessibles », et il doit
  expliquer à l'oral qu'il n'en fera aucun.
- Archipelago n'a pas cette notion : c'est une couche propre au site, qu'on ne renvoie ni au serveur AP ni au bridge.
- Vocabulaire retenu : « mettre de côté » et « mis de côté », plus doux que « ignorer ». Le mot suggère qu'on peut
  revenir dessus, et le choix est réversible.

## Acceptance Criteria

1. **Mettre de côté et reprendre.** Sur la page du slot (onglet Checks), chaque ligne de check, faisable ou non
   faisable, porte un bouton « Mettre de côté » à côté du bouton d'indice. Sur une ligne déjà mise de côté, le bouton
   devient « Reprendre ». Les deux actions prennent effet sans recharger la page (mise à jour optimiste, annulée si
   l'API répond une erreur).
2. **Affichage.** Dans chaque panneau (faisables, non faisables), les checks mis de côté sont sortis de la liste
   principale. Ils s'affichent dans une section repliée « Mis de côté (N) » en bas du panneau, en texte atténué et
   barré. L'en-tête du panneau indique entre parenthèses le nombre de checks à faire hors mis de côté ; la section
   repliée porte le sien (critère revu à la relecture du 2027-01-02, qui a gardé ce choix de l'implémentation).
3. **Qui peut écrire.** Seul un joueur du slot peut mettre de côté ou reprendre : le propriétaire, ou un co-joueur
   au sens de `SlotsPlayedBy::plays()`. La règle est la même que pour les indices (`ownsSlot`), admin compris. Pour
   tout autre utilisateur, l'API répond 403, et le bouton n'est pas rendu quand la page est en lecture seule
   (`readOnly`, story 53.9).
4. **Qui peut lire.** La liste des checks mis de côté d'un slot est lisible par quiconque peut lire ce slot
   (`canReadSlot`). Tous les inscrits d'un event voient donc les checks mis de côté des autres, en lecture seule.
5. **Compteur sur la grille.** Sur la grille de progression (`PlayerProgressGrid`), la carte d'un slot qui a au moins
   un check mis de côté affiche « · N mis de côté » à côté de « X checks accessibles ». Le compteur ne compte que les
   checks pas encore faits.
6. **Un check fait sort de la liste.** Quand un check mis de côté est finalement fait, il n'est plus compté ni
   affiché comme mis de côté. Le nettoyage se fait côté API, à la réception du calcul d'accessibilité poussé par le
   bridge.
7. **Aucun effet sur le suivi ni sur le BK.** `reachable_now`, `counts`, les listes du calcul d'accessibilité, la
   règle de blocage (`SlotBlockRule`), la notification de sortie de BK et le Passeur restent strictement inchangés.
   Un joueur dont tous les checks faisables sont mis de côté est toujours en BK.
8. **Aucune fuite du spoiler.** Ni l'API ni l'interface ne réagissent au contenu d'un check : pas d'avertissement du
   type « ce check contient un objet important », pas de refus. Mettre de côté un check qui contient un objet de
   progression est permis.
9. **Durée de vie.** Les checks mis de côté sont attachés à la session (id de session, numéro de slot AP, id
   d'emplacement). Ils survivent à une pause et à une relance depuis la sauvegarde. Ils disparaissent avec la session.
10. **Hors périmètre : les runs hebdo.** Une run hebdo est jouée seule et n'a pas de `SessionSlot` ; la page
    `weekly-run-slot-page.tsx` ne change pas.
11. Tests fonctionnels de l'API (droits, idempotence, nettoyage), tests jest des composants ; `composer gates` et
    `pnpm gates` verts.

## Tasks / Subtasks

- [x] **Domaine et persistance** (AC 9)
  - [x] Entité `App\Sessions\Domain\Entity\SetAsideCheck`, table `session_set_aside_check` :
    `id` VARCHAR(36), `session_id` VARCHAR(64), `slot_index` INTEGER (numéro de slot AP),
    `location_id` BIGINT (`int|string`, voir les notes), `location_name` VARCHAR(200), `set_aside_by` (user id),
    `created_at` `datetimetz_immutable`. Contrainte unique `(session_id, slot_index, location_id)`, index sur
    `session_id`.
  - [x] Interface `SetAsideCheckRepositoryInterface` dans `Sessions/Domain/Repository/`, implémentation Doctrine
    dans `Sessions/Infrastructure/Persistence/` : `findBySlot`, `countBySession` (renvoie `array<int,int>`, slot vers
    nombre), `find(session, slot, location)`, `save`, `remove`, `removeLocations(session, slot, list<int|string>)`.
  - [x] Migration `api/migrations/Version2026122110xxxx.php`, sur le modèle de `Version20260929100000.php`
    (`session_slot_block`). La suppression d'une session doit emporter ses lignes : regarder comment
    `session_slot_block` est nettoyé et faire pareil.
- [x] **Commandes** (AC 1, 3, 8)
  - [x] `Sessions/Application/Command/SetCheckAside.php` et `ResumeSetAsideCheck.php`. Le modèle est
    `PostItemBounty.php` : contrôle d'appartenance par `SessionQuery::doesUserOwnSlot`, exceptions Application
    typées. Les deux commandes sont idempotentes : mettre de côté un check déjà mis de côté, ou reprendre un check
    qui ne l'est pas, ne fait rien et n'est pas une erreur. Elles renvoient void.
  - [x] Aucune lecture du spoiler ni du contenu de l'emplacement (AC 8).
- [x] **Nettoyage des checks faits** (AC 6)
  - [x] Dans `ReachablePushController` (à la réception du résultat poussé par le bridge), appeler une commande
    `PruneDoneSetAsideChecks(sessionId, slotIndex, doneLocationIds)` avec les ids de `reachable_checked` et
    `checked_unreachable`. Une liste vide ne supprime rien. Le contrôleur reste fin : la commande fait le travail.
- [x] **API** (AC 3, 4, 5)
  - [x] Nouveau contrôleur `Sessions/Presentation/Controller/SetAsideCheckController.php` :
    - `GET /api/v1/sessions/{sessionId}/slots/{slotIndex}/set-aside-checks` : `canReadSlot`, sinon 403.
      Réponse `{"checks": [{"locationId": 123, "locationName": "Shop 1"}]}`. Le `locationId` est sérialisé en
      nombre JSON, comme le reste des ids d'emplacement côté front.
    - `PUT /api/v1/sessions/{sessionId}/slots/{slotIndex}/set-aside-checks/{locationId}`, corps
      `{"locationName": "..."}` (1 à 200 caractères) : `ownsSlot`, sinon 403. Répond 204.
    - `DELETE` sur la même route : `ownsSlot`, sinon 403. Répond 204.
    - `GET /api/v1/sessions/{sessionId}/set-aside-check-counts` : mêmes droits que `GET /sessions/{runId}/players`.
      Réponse `{"counts": {"<slotIndex>": n}}`, les slots à 0 sont omis.
    - `requirements: ['locationId' => '\d+']`, session inconnue : 404.
  - [x] Les helpers `isAuthorized`, `ownsSlot`, `canReadSlot` vivent aujourd'hui en privé dans
    `PlayerStateController` (L656-L695). Ne pas les recopier une quatrième fois : les extraire dans un service de
    Presentation partagé, ou passer par les méthodes de `SessionQuery` comme le fait `ItemBountyController`.
- [x] **Frontend : page du slot** (AC 1, 2, 3)
  - [x] `features/reachability/` : fonctions `fetchSetAsideChecks`, `setCheckAside`, `resumeSetAsideCheck`
    (`apiFetch`, comme le reste de la page, sans TanStack).
  - [x] `check-row.tsx` : prop optionnelle `onToggleSetAside?: (check) => Promise<void>` et `setAside: boolean`.
    Le bouton se place dans la rangée de droite, à côté de `HintButton` (L177-L184). C'est un bouton icône avec un
    `aria-label` explicite et un `title`, et il garde la même taille sur mobile (rangée `flex justify-between`).
  - [x] `check-panels.tsx` (`CheckListPanel`, L206-L275) : prop `setAsideIds: ReadonlySet<number>`. Les lignes mises
    de côté sortent de la liste et vont dans la section repliée (`<details>`). Le filtre texte s'applique aussi à
    cette section. L'en-tête affiche le nombre à faire (le total a été abandonné, voir AC 2).
  - [x] `personal-run-slot-detail-page.tsx` (page commune event et partie perso) : charger la liste au montage, la
    tenir dans un état local, passer `onToggleSetAside` seulement si `!readOnly` (même endroit que les handlers
    d'indice, L1059 et L1071). La page admin (`admin-slot-reachability-page.tsx`) affiche la section en lecture
    seule.
  - [x] Le calcul d'accessibilité remplace tout l'état à chaque push Mercure : les checks mis de côté vivent dans un
    état séparé, jamais fusionné dans `ReachabilityData`.
- [x] **Frontend : grille** (AC 5)
  - [x] `PlayerProgressGrid` : charger `set-aside-check-counts` au montage, puis à chaque message Mercure `players`,
    au plus une fois par minute. Dans `SlotCard` (L436-L447), ajouter « · N mis de côté » quand N > 0, dans le style
    atténué. Ne pas toucher au calcul `isBK` (L345-L348).
- [x] **Tests** (AC 11)
  - [x] Fonctionnel `tests/Functional/SetAsideCheckTest.php`, avec les helpers de `PlayerStateTest`
    (`twoRegistrantsWithSlots`, `createPlayersSnapshot`, `createSlot`, `createRunningSession`) :
    - le propriétaire met de côté puis reprend ;
    - un co-joueur peut écrire ;
    - un autre inscrit lit mais reçoit 403 en écriture ;
    - un anonyme reçoit 401 ;
    - le PUT est idempotent, le DELETE sur un check absent répond 204 ;
    - les compteurs par slot ;
    - le push d'accessibilité retire les checks faits.
  - [x] Ajouter les nouvelles routes au data provider des routes gardées de `PlayerStateTest` (L511-L513) s'il
    couvre ce cas.
  - [x] Unitaire des commandes, avec des stubs de repository.
  - [x] Jest :
    - `CheckRow` affiche le bouton seulement avec le handler ;
    - `CheckListPanel` range les checks mis de côté dans la section, avec le bon compteur ;
    - la carte de la grille affiche « N mis de côté » seulement si N > 0 ;
    - un test vérifie que `isBK` ne change pas.
- [x] Gates : `./scripts/gates.sh`.

### Review Findings

Relecture du 2027-01-02 (après livraison).

- [x] [Review][Decision] En-tête sans le total (AC 2) : Jean garde l'affichage actuel, le critère est revu
- [x] [Review][Patch] Deux écritures simultanées du même check (double clic, deux co-joueurs) finissaient en violation
  d'unicité et en 500 : insertion `ON CONFLICT DO NOTHING` [api/src/Sessions/Infrastructure/Doctrine/DoctrineSetAsideCheckRepository.php]
- [x] [Review][Patch] Un refus annulait toute la liste, y compris la bascule d'un autre check faite entre-temps ; un
  double clic pouvait arriver au serveur dans le désordre ; une lecture en cours écrasait l'écriture optimiste :
  annulation limitée au check, clic ignoré pendant la requête, `cancelQueries` [frontend/src/features/reachability/use-set-aside-checks.ts]
- [x] [Review][Patch] Un nettoyage en échec faisait répondre 500 au bridge pour un envoi déjà enregistré
  [api/src/Sessions/Application/Service/ReachablePushRecorder.php]
- [x] [Review][Defer] Aucune limite au nombre de lignes par slot, ni contrôle que l'emplacement existe - deferred
- [x] [Review][Defer] Le compteur de la grille compte un check fait jusqu'au prochain envoi du suivi - deferred
- [x] [Review][Defer] Octet NUL dans le nom ou numéro de slot hors `INT` : 500 au lieu de 422 (admin seulement pour le second) - deferred

## Dev Notes

### Architecture et contraintes

- Les listes de checks viennent du bridge. L'API ne stocke pas quels emplacements sont faits :
  `GET .../reachable` (`PlayerStateController::slotReachable`, L578-L654) relaie le bridge, et seul
  `ReachabilityForPlayer::forPlayer()` filtre au passage. Les checks mis de côté sont donc une **donnée à part**,
  croisée côté front. Ne jamais les retirer de `reachable_unchecked` ni de `counts.reachable_now`, ni dans le bridge,
  ni dans `ReachabilityForPlayer` (AC 7).
- **Clé** : `(session_id, slot_index, location_id)`, et non `session_slot_id`. C'est le choix de `SlotBlockEpisode`
  et de `PasseurOpening` (unique `session_id, finding_slot, location_id`).
- **Id d'emplacement** : un id AP est unique **dans un seul jeu**. Ici la clé contient le slot, donc le jeu : pas
  d'ambiguïté. Les ids peuvent dépasser 2^31 : colonne `Types::BIGINT`, propriété `int|string`, comme dans
  `SessionFeedEvent` (L60, L71) et `PasseurOpening` (L47).
- **Appartenance** : `SessionQuery::doesUserOwnSlot` (L142-L152) résout le numéro de slot AP en nom par le dernier
  snapshot des joueurs, puis le joueur par `SlotsPlayedBy::plays()` (co-joueurs compris). Il refuse s'il n'y a pas
  de snapshot : c'est le comportement voulu.
- **Grille** : `GET /sessions/{runId}/players` renvoie le JSON du bridge sans DTO. On n'y fusionne rien ; le
  compteur passe par son propre endpoint. Les slots de `PlayersState.slots` sont indexés par numéro de slot AP en
  chaîne, la même clé que la réponse de `set-aside-check-counts`.
- Mapping Doctrine par attributs PHP sur le constructeur promu, `final class`, `Domain/Entity/`
  (`config/packages/doctrine.yaml`, `Sessions: type: attribute`).
- Pas de `date()` : `ClockInterface` pour `created_at`.
- Messages d'erreur et libellés en français, sans em-dash ni en-dash.

### Fichiers à toucher

- API, nouveaux :
  - `Sessions/Domain/Entity/SetAsideCheck.php`
  - `Sessions/Domain/Repository/SetAsideCheckRepositoryInterface.php`
  - `Sessions/Infrastructure/Persistence/DoctrineSetAsideCheckRepository.php`, en suivant le nommage des voisins
  - `Sessions/Application/Command/{SetCheckAside,ResumeSetAsideCheck,PruneDoneSetAsideChecks}.php`
  - `Sessions/Presentation/Controller/SetAsideCheckController.php`
  - la migration
- API, modifié : `Sessions/Presentation/Controller/ReachablePushController.php`.
- Front, modifiés :
  - `features/reachability/{check-row,check-panels}.tsx` (+ les types et l'API de la feature)
  - `features/personal-runs/personal-run-slot-detail-page.tsx`
  - `features/admin/admin-slot-reachability-page.tsx`
  - `components/session/PlayerProgressGrid.tsx`

### Phase 2, hors périmètre : mettre de côté les `exclude_locations` automatiquement

- Le YAML part tel quel au générateur (story 9.61), et l'API ne l'interprète pas.
- Lire `exclude_locations` dans le YAML ne suffit pas : un joueur peut y mettre un **groupe** d'emplacements, qui ne
  se résout qu'avec les données de l'apworld.
- La source fiable est le multiworld généré, c'est-à-dire les emplacements marqués exclus après la génération. Il
  faudra que le script de génération (image archipelago) les exporte, puis que l'orchestrateur et l'API les
  récupèrent pour créer les lignes `SetAsideCheck` à la fin de la génération. Story à part, multi-dépôts.

### References

- `frontend/src/features/reachability/check-row.tsx` L151-L198 (`CheckRow`, `HintButton` L177-L184)
- `frontend/src/features/reachability/check-panels.tsx` L206-L275 (`CheckListPanel`)
- `frontend/src/features/personal-runs/personal-run-slot-detail-page.tsx` (`readOnly` L253, panneaux L1052-L1075,
  handlers d'indice L677-L713)
- `frontend/src/features/personal-runs/slot-access.ts` (`isReadOnlySlot`, story 53.9)
- `frontend/src/components/session/PlayerProgressGrid.tsx` (`SlotCard` L342-L458, `isBK` L345-L348)
- `api/src/Sessions/Presentation/Controller/PlayerStateController.php` (`ownsSlot` L670, `canReadSlot` L683)
- `api/src/Sessions/Presentation/Controller/ItemBountyController.php` et
  `api/src/Sessions/Application/Command/PostItemBounty.php` (modèle d'écriture par un joueur du slot)
- `api/src/Sessions/Application/Query/SessionQuery.php` (`doesUserOwnSlot` L142)
- `api/src/Sessions/Domain/Service/SlotBlockRule.php` (règle de BK, à ne pas toucher)
- `api/src/Sessions/Domain/Entity/PasseurOpening.php`, `SlotBlockEpisode.php` (clé par session et slot)
- `api/tests/Functional/PlayerStateTest.php` (helpers et data provider des routes gardées)

## Dev Agent Record

### Agent Model Used

Claude Opus 5.5

### Debug Log References

- Premier passage de `./scripts/gates.sh` : 4 avertissements PHPUnit « Cannot rename ... var/cache/test » (course
  Windows des 8 workers ParaTest sur le conteneur qui venait de changer). Cache réchauffé, second passage vert.

### Completion Notes List

Écarts assumés par rapport aux tâches :

- **Clé primaire composite** `(session_id, slot_index, location_id)`, sans colonne `id`, comme `session_slot_block`.
  Pas de nettoyage à la suppression d'une session : `session_slot_block` n'en a pas non plus.
- **Fabrique `SetAsideCheck::create()`** : le validateur DDD refuse un nom en `set*` sur une entité (AC-D5).
- **Droits dans l'Application** : `SetAsideCheckAccess` (Support) applique les règles des indices et lève les
  exceptions typées. Le contrôleur fait un seul appel par action (AC-P4), sans recopier les helpers de
  `PlayerStateController`.
- **TanStack Query** côté front (`useSetAsideChecks`, compteurs de la grille), conformément à AC-API4, au lieu de
  `apiFetch` + `useState` comme le reste de la page. Les fonctions d'écriture renvoient un booléen (AC-API2) ;
  la bascule est optimiste et revient en arrière sur un refus.
- **Compteur de la grille** relu toutes les 60 s (et après chaque bascule du joueur), plutôt qu'à chaque message
  Mercure `players` : plus simple, et le compteur bouge peu.
- **En-tête des panneaux** : il affiche le nombre de checks à faire (hors mis de côté) ; la section repliée porte
  le sien. Un check mis de côté n'offre plus l'indice tant qu'il n'est pas repris.
- **Page admin** : la section s'affiche en lecture seule.

### File List

- `api/migrations/Version20261222100000.php` (nouveau)
- `api/src/Sessions/Domain/Entity/SetAsideCheck.php` (nouveau)
- `api/src/Sessions/Domain/Repository/SetAsideCheckRepositoryInterface.php` (nouveau)
- `api/src/Sessions/Infrastructure/Doctrine/DoctrineSetAsideCheckRepository.php` (nouveau)
- `api/src/Sessions/Application/Support/SetAsideCheckAccess.php` (nouveau)
- `api/src/Sessions/Application/Query/SetAsideChecksQuery.php` (nouveau)
- `api/src/Sessions/Application/Command/SetCheckAside.php`, `ResumeSetAsideCheck.php`,
  `PruneDoneSetAsideChecks.php` (nouveaux)
- `api/src/Sessions/Presentation/Controller/SetAsideCheckController.php` (nouveau)
- `api/src/Sessions/Presentation/Controller/ReachablePushController.php`
- `api/config/services.yaml`
- `api/tests/Functional/SetAsideCheckTest.php`, `api/tests/Unit/Sessions/SetAsideCheckTest.php`,
  `api/tests/Unit/Sessions/PruneDoneSetAsideChecksTest.php` (nouveaux)
- `frontend/src/features/reachability/set-aside-api.ts`, `use-set-aside-checks.ts`, `set-aside.test.tsx` (nouveaux)
- `frontend/src/features/reachability/check-row.tsx`, `check-panels.tsx`
- `frontend/src/features/personal-runs/personal-run-slot-detail-page.tsx`
- `frontend/src/features/admin/admin-slot-reachability-page.tsx`
- `frontend/src/components/session/PlayerProgressGrid.tsx`
