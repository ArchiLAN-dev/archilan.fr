# Story 57.6 - Administration du vote

**Status:** review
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

- [x] **Task 1** - Commandes `RemoveGameProposal` et `CloseGameProposals` ; colonne `game_proposals_closed_at`.
- [x] **Task 2** - Requête admin détaillée.
- [x] **Task 3** - Section du hub admin.
- [x] **Task 4** - Tests et gates.

## Dev Agent Record

### Réalisé

- Event : `game_proposals_closed_at`, `closeGameProposals(bool)`, `areGameProposalsOpen` (vote ouvert et propositions
  non fermées). `ProposeGame` refuse en 409 `game_proposals_closed` ; le vote continue.
- Proposition : `removed_by_admin_at` et `removal_reason` (200 caractères), `removeByAdmin` ; une proposition retirée
  n'est plus active (hors liste publique, plus de vote, sort du programme) mais la ligne reste : le même jeu ne peut
  pas être reproposé (409 `game_proposal_removed`, avec le motif). Migration `Version20261208150000`.
- Commande `ModerateGameProposals` (`remove`, `closeProposals`) plutôt que deux commandes séparées.
- Routes admin : `GET /api/v1/admin/events/{id}/game-proposals` (liste détaillée avec noms des votants et
  possesseurs encore inscrits, retirées en dernier), `DELETE .../game-proposals/{proposalId}` (`{"reason"}`),
  `PUT .../game-proposals-closed` (`{"closed"}`). Requête `DbalAdminGameProposalsQuery` en QueryBuilder DBAL.
- Lecture publique : `vote.proposalsOpen`, `myRemoved` (les propositions retirées du lecteur, avec motif ; vide pour
  les autres). Les noms des votants n'y figurent pas.
- Front : panneau « Propositions » sur `/admin/evenements/{id}/vote` (page déjà reliée au hub de l'event par
  l'entrée « Vote sur les jeux » de la 57.3) : noms, joueurs, plateformes, alerte de taille, retrait avec motif,
  fermer/rouvrir les propositions, liste des retirées. Côté inscrit : message « propositions fermées » et motif de
  retrait visible de l'auteur.

### Écarts

- Pas de nouvelle section dans la page du hub : la page « Vote sur les jeux » ouverte depuis le hub regroupe
  réglages, jeux retenus et liste détaillée.
- Tests front en rendu statique (`renderToStaticMarkup`) comme le reste du module, pas via `jsdom-environment.mjs`.

### Tests

- `tests/Functional/GameVoteModerationApiTest.php`, `tests/Unit/GameProposals/GameProposalTest.php`,
  `tests/Unit/Events/EventGameVoteTest.php`.
- `frontend/src/features/game-proposals/game-proposals.test.tsx`.
