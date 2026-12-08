# Story 57.5 - Clôture du vote et jeux retenus

**Status:** ready-for-dev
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

- [ ] **Task 1** - Event : `game_vote_closed_at` (clôture manuelle) ; proposition : `selected_rank` (nullable).
- [ ] **Task 2** - Commandes `CloseGameVote` et `SelectEventGames` ; annonce après commit.
- [ ] **Task 3** - Gabarit de mail et type de notification ; lien Steam.
- [ ] **Task 4** - Front : page de l'event et Mon event.
- [ ] **Task 5** - Tests et gates.

## Dev Notes

- Règle transverse : effets de bord (mail, notification) dispatchés après le commit de la transaction.
- Délivrabilité : mémoire `email_deliverability`.
