# Story 57.4 - Voter et dire « je l'ai déjà »

**Status:** review
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-08
**Issue:** #1257
**Dépend de:** 57.3.

## Story

En tant qu'inscrit à un event avec vote,
je veux voter pour tous les jeux qui me tentent et dire ceux que je possède déjà,
afin que l'orga choisisse un jeu qui plaît et que le groupe peut vraiment lancer.

## Décisions

1. **Vote par approbation** : une voix par inscrit et par proposition, sans limite de nombre. On vote et on retire son
   vote librement jusqu'à la fin du vote.
2. **Possession** : case « je l'ai déjà » par inscrit et par proposition, indépendante du vote (on peut posséder un jeu
   sans vouloir y jouer). Utile surtout pour les jeux payants.
3. **Proposer = voter** : l'auteur d'une proposition vote automatiquement pour elle ; il peut retirer ce vote.
4. **Classement** : par nombre de votes, puis nombre de possesseurs, puis date de proposition. Affiché en direct sur la
   page de l'event : votes, possesseurs, nombre de joueurs, plateformes.
5. **Alerte de taille** : quand le maximum de joueurs connu (en ligne ou en local, le plus grand) est inférieur au
   nombre d'inscrits non annulés, la proposition affiche « jusqu'à N joueurs, X inscrits ». Pas d'alerte quand le
   nombre est inconnu.
6. **Anonymat** : le public voit les totaux ; un inscrit voit ses propres choix ; les noms des votants ne sont visibles
   que par les admins (57.6).
7. **Désinscription** : les votes et possessions d'une inscription annulée ne comptent plus (filtre à la lecture, pas
   de suppression).

## Critères d'acceptation

1. Un inscrit vote et retire son vote sur plusieurs propositions ; le total se met à jour.
2. Un inscrit coche « je l'ai déjà » indépendamment du vote.
3. Le classement suit l'ordre défini ; l'alerte de taille s'affiche quand elle s'applique.
4. Après la fin du vote ou pour un non-inscrit, voter renvoie une erreur lisible.
5. Une inscription annulée ne compte plus dans les totaux.

## Tests et gates

6. Unitaires : classement, alerte de taille. Fonctionnels : vote, retrait, possession, fenêtre, droits, annulation
   d'inscription. Front : boutons de vote et de possession (états optimistes), classement, alerte.
7. `composer gates` et `pnpm gates` verts.

## Tasks / Subtasks

- [x] **Task 1** - Stockage des votes et possessions (une table `game_proposal_reaction` à deux drapeaux, ou deux
  tables), migration.
- [x] **Task 2** - Commandes `CastGameVote`, `WithdrawGameVote`, `MarkGameOwned`, `UnmarkGameOwned` ; vote auto de
  l'auteur, et doublon de 57.3 qui devient un vote.
- [x] **Task 3** - Requête de classement (totaux filtrés sur les inscriptions actives, choix de l'inscrit courant).
- [x] **Task 4** - Front : section « Jeux proposés » avec vote, possession, classement, alerte.
- [x] **Task 5** - Tests et gates.

## Dev Agent Record

### Choix

- **Stockage** : une table `game_proposal_reaction` (clé proposition + membre, drapeaux `voted` et `owns`), entité
  `GameProposalReaction`. La migration `Version20261208130000` donne aux propositions existantes le vote de leur auteur.
- **Commandes** : une seule commande `ReactToGameProposal` (méthodes `vote` et `own`, idempotentes) au lieu des quatre
  prévues ; routes `PUT .../game-proposals/{id}/vote` (`{"voted": bool}`) et `PUT .../owned` (`{"owned": bool}`).
- **Proposer = voter** : `ProposeGame` enregistre le vote de l'auteur ; un doublon devient un vote, la réponse le dit
  (`meta.message` « Ce jeu est déjà proposé : ton vote est compté. »).
- **Retrait** : refusé (409 `game_proposal_has_votes`) dès qu'un autre inscrit actif vote pour la proposition.
- **Lecture** : totaux filtrés sur les inscriptions non annulées (jointure à la lecture), choix du membre courant
  seulement s'il est inscrit, nombre d'inscrits ; classement et alerte de taille dans `GameProposalRanking` (pur).
- **Front** : boutons « Voter » et « Je l'ai déjà » avec mise à jour immédiate (`withReaction`) puis relecture,
  rafraîchissement toutes les 30 s tant que le vote est ouvert, alerte « Jusqu'à N joueurs, X inscrits ».

### Tests

- `tests/Unit/GameProposals/GameProposalRankingTest.php`, `tests/Functional/GameProposalsApiTest.php` (vote, retrait
  du vote, possession, doublon, fenêtre, droits, annulation, retrait bloqué, classement, alerte).
- `frontend/src/features/game-proposals/game-proposals.test.tsx`.
