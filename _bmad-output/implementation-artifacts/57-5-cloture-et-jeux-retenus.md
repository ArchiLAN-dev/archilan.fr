# Story 57.5 - Clôture du vote et jeux retenus

**Status:** review
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-08
**Issue:** #1258
**Dépend de:** 57.4.

## Story

En tant qu'orga d'une soirée votée,
je veux retenir le ou les jeux de la soirée en m'appuyant sur le vote, et l'annoncer aux inscrits,
afin que chacun sache à quoi on joue et puisse l'installer ou l'acheter à temps.

## Décisions

1. **Clôture** : à `game_vote_closes_at`, propositions et votes sont figés (règle évaluée avec l'horloge à la lecture
   et à l'écriture, pas de tâche planifiée). L'admin peut aussi clore à la main avant la date.
2. **Le vote est indicatif** : l'admin retient un ou plusieurs jeux parmi les propositions, dans l'ordre qu'il veut,
   quel que soit le classement. Retenir avant la date de fin clôt le vote.
3. **Annonce** : la première retenue déclenche, après le commit, une notification aux inscrits non annulés (centre de
   notifications) et un mail. Changer la sélection ensuite envoie une notification « mise à jour », sans mail.
4. **Affichage** : sur la page de l'event et dans Mon event, les jeux retenus passent en tête avec un badge
   « Au programme », jaquette, plateformes, nombre de joueurs, et un lien Steam quand IGDB le connaît
   (`fetchSteamAppId`). Le classement complet reste visible en dessous, figé.
5. **Rien de retenu** : le classement figé reste affiché, sans badge.

## Critères d'acceptation

1. Après la date de fin, on ne propose et ne vote plus ; l'admin peut clore plus tôt.
2. L'admin retient un ou plusieurs jeux ; ils s'affichent en tête avec le badge.
3. Les inscrits reçoivent une notification et un mail à la première retenue, une notification seule aux suivantes.
4. Un non-admin ne peut ni clore ni retenir.

## Tests et gates

5. Fonctionnels : clôture par la date et à la main, retenue (droits, ordre, clôture induite), annonce après commit
   (une fois avec mail, puis sans). Front : badge, ordre, état figé.
6. `composer gates` et `pnpm gates` verts.

## Tasks / Subtasks

- [x] **Task 1** - Event : `game_vote_closed_at` (clôture manuelle) ; proposition : `selected_rank` (nullable).
- [x] **Task 2** - Commandes `CloseGameVote` et `SelectEventGames` ; annonce après commit.
- [x] **Task 3** - Gabarit de mail et type de notification ; lien Steam.
- [x] **Task 4** - Front : page de l'event et Mon event.
- [x] **Task 5** - Tests et gates.

## Dev Notes

- Règle transverse : effets de bord (mail, notification) dispatchés après le commit de la transaction.
- Délivrabilité : mémoire `email_deliverability`.

## Dev Agent Record

### Réalisé

- Event : `game_vote_closed_at` (clôture à la main, `closeGameVote`), `game_vote_announced_at` (`announceGames` vrai
  la première fois seulement, pour le mail unique). Une nouvelle date de fin postérieure rouvre un vote clos à la main.
- Proposition : `selected_rank` (place au programme) et `steam_app_id` (lu sur IGDB à la retenue, au mieux).
  Migration `Version20261208140000`.
- Commandes `CloseGameVote` (`POST /api/v1/admin/events/{id}/game-vote/close`) et `SelectEventGames`
  (`PUT /api/v1/admin/events/{id}/game-picks`, `{"proposalIds": [...]}` dans l'ordre ; `[]` vide le programme sans
  prévenir). Retenir clôt le vote. Un seul flush (event + propositions), annonce après.
- Annonce : `EventGamesAnnouncer`, un job `NotifyEventGamesRecipientJob` par inscrit non annulé (async) ; types
  `event_games_selected` (cloche + push, mail `EventGamesSelectedEmail` la première fois) et `event_games_updated`
  (cloche seule par défaut). Préférences, push, centre de notifications et carte des préférences à jour.
- Lecture : les jeux retenus en tête dans leur ordre, puis le classement du vote ; badge « Au programme » et lien
  Steam. Section ajoutée à « Mon event » (en plus de la page de l'event et du récap).
- Admin : bloc « Jeux retenus » sur `/admin/evenements/{id}/vote` (retenir, ordonner, retirer, clore le vote).

### Écarts

- Pas de route dédiée « Mon event » : la même section est posée dans l'emplacement « jeu » de l'espace inscrit.
- Vider le programme ne prévient personne (rien à annoncer).

### Tests

- `tests/Functional/GamePicksApiTest.php`, `tests/Unit/Events/EventGameVoteTest.php`,
  `tests/Unit/GameProposals/GameProposalRankingTest.php`, `HtmlEmailsTest`, `PushMessageFactoryTest`.
- `frontend/src/features/game-proposals/game-proposals.test.tsx`.
