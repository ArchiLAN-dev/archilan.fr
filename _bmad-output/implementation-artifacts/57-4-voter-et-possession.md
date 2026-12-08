# Story 57.4 - Voter et dire « je l'ai déjà »

**Status:** ready-for-dev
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

- [ ] **Task 1** - Stockage des votes et possessions (une table `game_proposal_reaction` à deux drapeaux, ou deux
  tables), migration.
- [ ] **Task 2** - Commandes `CastGameVote`, `WithdrawGameVote`, `MarkGameOwned`, `UnmarkGameOwned` ; vote auto de
  l'auteur, et doublon de 57.3 qui devient un vote.
- [ ] **Task 3** - Requête de classement (totaux filtrés sur les inscriptions actives, choix de l'inscrit courant).
- [ ] **Task 4** - Front : section « Jeux proposés » avec vote, possession, classement, alerte.
- [ ] **Task 5** - Tests et gates.
