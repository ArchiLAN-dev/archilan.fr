# Story 57.3 - Proposer un jeu pour un event

**Status:** review
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-08
**Issue:** #1256
**Dépend de:** 57.2 (recherche IGDB).

## Story

En tant qu'inscrit à un event avec vote,
je veux proposer un ou plusieurs jeux que j'aimerais jouer ce soir-là,
afin que le groupe puisse choisir parmi des idées venues des joueurs.

## Décisions

1. **Réglage sur l'event** : `game_vote_enabled` (booléen, faux par défaut) et `game_vote_closes_at` (date, par défaut
   le début de l'event moins 24 h, modifiable par l'admin, jamais après le début de l'event). Indépendant de
   `game_selection_enabled` (mode mixte permis).
2. **Nouveau module** `api/src/GameProposals` (Domain, Application, Infrastructure, Presentation). Entité
   `GameProposal` : id, eventId, igdbId, nom, slug, jaquette, plateformes, joueurs max en ligne et en local, auteur,
   date, `withdrawnAt`, `removedByAdminAt`. Unicité (eventId, igdbId) sur les propositions actives.
3. **Qui propose** : un membre avec une inscription non annulée à l'event, tant que le vote est ouvert et que l'admin
   n'a pas fermé les propositions (57.6).
4. **Données IGDB relues côté serveur** : le client n'envoie que `igdbId` ; l'API relit le jeu (57.2) et copie ses
   infos. Aucune ligne n'est créée dans la table `game` du catalogue.
5. **Doublon** : proposer un jeu déjà proposé ne crée rien et enregistre un vote de l'inscrit pour ce jeu (57.4) ; la
   réponse le dit (« déjà proposé, ton vote est compté »). Avant 57.4, la réponse renvoie seulement la proposition
   existante.
6. **Limite** : 5 propositions actives par inscrit et par event, pour éviter qu'un seul joueur remplisse la liste.
7. **Retrait** : l'auteur retire sa proposition tant qu'aucun autre inscrit n'a voté pour elle.
8. **Inscription** : quand le vote est actif, une étape facultative « Propose un jeu » s'ajoute au parcours (après
   `/jeux` si la sélection Archipelago est active, sinon juste après la réservation), avec un bouton « Passer ». Une
   proposition n'est jamais requise pour confirmer.
9. **Page de l'event** : section « Jeux proposés » visible de tous (lecture), formulaire réservé aux inscrits.

## Critères d'acceptation

1. Un admin active le vote sur un event et règle sa date de fin.
2. Un inscrit propose un jeu depuis l'inscription ou la page de l'event ; la proposition affiche jaquette, plateformes
   et nombre de joueurs.
3. Un non-inscrit, ou un inscrit après la fin du vote, ne peut pas proposer (403 ou 409 avec code lisible).
4. Un jeu déjà proposé n'est pas dupliqué.
5. La limite de 5 propositions est respectée ; l'auteur retire sa proposition sans vote d'autrui.
6. L'étape d'inscription se passe sans proposer ; la confirmation n'en dépend pas.

## Tests et gates

7. Unitaires domaine (unicité, retrait, fenêtre). Fonctionnels : droits, doublon, limite, retrait, fin du vote, event
   sans vote (404). Front : étape facultative, section de l'event.
8. Architecture DDD : `app:architecture:ddd` vert avec le nouveau module.
9. `composer gates` et `pnpm gates` verts.

## Tasks / Subtasks

- [x] **Task 1** - Event : colonnes `game_vote_enabled`, `game_vote_closes_at`, validation, formulaire admin.
- [x] **Task 2** - Module `GameProposals` : entité, repository, migration, commandes `ProposeGame` et
  `WithdrawGameProposal`.
- [x] **Task 3** - Requête `EventGameProposalsQuery` (liste publique) et contrôleurs.
- [x] **Task 4** - Front : étape facultative du parcours, section « Jeux proposés » de l'event.
- [x] **Task 5** - Tests et gates.

## Dev Notes

- Mémoire `feedback_ddd_application_layer` : interfaces de repository dans Application, DBAL dans Infrastructure.
- Inscription non annulée : `Registration::STATUS_RESERVED` (une inscription confirmée reste `reserved` avec
  `submittedAt`).
- Horloge injectée (`ClockInterface`) pour la fenêtre de vote.

## Dev Agent Record

### Écarts au cadrage

- **Étape d'inscription** : pas de nouvelle page dans l'entonnoir. La section « Jeux proposés » s'affiche sur le récap
  de l'inscription (où mène toute réservation, avec ou sans sélection Archipelago) et sur la page de l'event. Elle est
  facultative par construction : rien à passer, la confirmation n'en dépend pas. À trancher par Jean si une vraie
  étape avec « Passer » est voulue.
- **`removedByAdminAt`** : laissé à la 57.6 (modération admin), qui ajoutera la colonne avec son usage.
- **Retrait** : sans vote en 57.3, l'auteur retire toujours ; la règle « aucun vote d'autrui » arrive avec la 57.4.

### Réalisé

- Event : `game_vote_enabled`, `game_vote_closes_at` (veille du début par défaut, jamais après le début, gardé quand
  on coupe puis rallume), `configureGameVote`, `isGameVoteOpen`. Commande `ConfigureGameVote`, route
  `PUT /api/v1/admin/events/{id}/game-vote`. Vue admin (`gameVoteEnabled`, `gameVoteClosesAt`) et fiche publique
  (`gameVote: {closesAt, open} | null`).
- Contexte `GameProposals` (validateur DDD, services, mapping Doctrine, liste de `api/CLAUDE.md`) : entité
  `GameProposal` avec index unique partiel (event_id, igdb_id) sur les propositions actives, `ProposeGame` (relit le
  jeu via `IgdbHttpClientInterface::fetchGameCard`, doublon = proposition existante avec 200, limite 5, course perdue
  = 409 `game_proposal_taken`), `WithdrawGameProposal`, `EventGameProposals` + `DbalEventGameProposalsQuery`
  (pseudo communautaire sinon nom du compte). Routes `GET|POST /api/v1/events/{id}/game-proposals`,
  `DELETE /api/v1/events/{id}/game-proposals/{proposalId}`. Migration `Version20261208120000`.
- Front : `GameProposalsSection` (page de l'event si `hasGameVote`, récap d'inscription), page admin
  `/admin/evenements/{id}/vote`, entrée « Vote sur les jeux » dans le hub et la barre d'onglets.
- Tests : `tests/Unit/Events/EventGameVoteTest.php`, `tests/Functional/GameProposalsApiTest.php`,
  `frontend/src/features/game-proposals/game-proposals.test.tsx`, hub mis à jour.
