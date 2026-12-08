# Story 57.6 - Administration du vote

**Status:** ready-for-dev
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-08
**Issue:** #1259
**Dépend de:** 57.3 ; s'enrichit de 57.4 et 57.5.

## Story

En tant qu'admin d'un event avec vote,
je veux une vue complète des propositions et de quoi les modérer,
afin de garder une liste propre et de retenir les jeux en connaissance de cause.

## Décisions

1. **Section « Vote sur les jeux » dans le hub de l'event** (3.17), visible quand le vote est actif : réglages (actif,
   date de fin, propositions fermées), liste détaillée, actions. Pas de bouton en plus dans la liste des events
   (mémoire `admin_event_hub`).
2. **Liste détaillée** : par proposition, auteur, votes et possesseurs avec leurs noms, nombre de joueurs, plateformes,
   alerte de taille.
3. **Retrait admin** : une proposition hors sujet est retirée avec un motif court, visible de son auteur ; ses votes ne
   comptent plus. Pas de suppression physique.
4. **Fermer les propositions** sans fermer le vote : on ne propose plus, on vote encore sur la liste existante.
5. **Retenue** (57.5) se fait depuis cette section.

## Critères d'acceptation

1. Le hub affiche la section avec réglages et liste détaillée quand le vote est actif.
2. L'admin retire une proposition avec un motif ; elle disparaît du classement public et son auteur voit le motif.
3. L'admin ferme les propositions ; les inscrits votent encore mais ne proposent plus.
4. Seuls les admins voient les noms des votants.

## Tests et gates

5. Fonctionnels : droits, retrait, fermeture des propositions, noms des votants réservés aux admins. Front : section
   du hub (tests DOM via `jsdom-environment.mjs`).
6. `composer gates` et `pnpm gates` verts.

## Tasks / Subtasks

- [ ] **Task 1** - Commandes `RemoveGameProposal` et `CloseGameProposals` ; colonne `game_proposals_closed_at`.
- [ ] **Task 2** - Requête admin détaillée.
- [ ] **Task 3** - Section du hub admin.
- [ ] **Task 4** - Tests et gates.
