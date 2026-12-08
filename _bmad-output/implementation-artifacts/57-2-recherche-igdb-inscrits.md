# Story 57.2 - Recherche IGDB pour les inscrits

**Status:** ready-for-dev
**Epic:** 57 - Events hors Archipelago (`_bmad-output/planning-artifacts/epics/epic-57-events-hors-archipelago.md`)
**Date:** 2026-12-08
**Issue:** #1255
**Dépend de:** rien (prérequis de 57.3).

## Story

En tant que membre qui veut proposer un jeu pour une soirée,
je veux chercher n'importe quel jeu par son nom et voir combien de joueurs il accepte,
afin de proposer un jeu qui existe vraiment et qui convient à un groupe.

## Décisions

1. **Nouvelle route membre** : `GET /api/v1/igdb/search?q=` réservée aux membres connectés. La route admin existante
   (`/api/v1/admin/igdb/search`) ne change pas.
2. **Résultat enrichi** : en plus de `igdbId`, nom, slug, jaquette, on renvoie les plateformes et le nombre de joueurs
   maximum en ligne et en local, lus dans `multiplayer_modes` (champs `onlinemax`, `offlinemax`, `onlinecoopmax`,
   `offlinecoopmax`), en une seule requête IGDB par recherche (champs étendus, pas une requête par jeu). Un jeu sans
   `multiplayer_modes` renvoie `null` : « nombre de joueurs inconnu », jamais un chiffre inventé.
3. **Protection du quota** : cache des réponses par requête normalisée (minuscules, espaces réduits), 24 h ; limite de
   débit par utilisateur (par exemple 20 recherches par minute) via le RateLimiter Symfony ; longueur minimale de 2
   caractères. Une erreur IGDB renvoie une liste vide et un code lisible, sans 500.
4. **Lecture unitaire** : une méthode du port relit un jeu par `igdbId` (mêmes champs) ; 57.3 s'en sert pour copier
   des données fiables plutôt que celles envoyées par le client.

## Critères d'acceptation

1. Un membre connecté cherche un jeu et reçoit nom, jaquette, plateformes et nombre de joueurs (ou inconnu).
2. Un visiteur anonyme reçoit 401.
3. Une recherche répétée est servie par le cache sans appel IGDB.
4. Au-delà de la limite, la route renvoie 429.
5. Le composant de recherche front (champ avec suggestions, attente de saisie) est réutilisable par 57.3.

## Tests et gates

6. Fonctionnels avec `StubIgdbHttpClient` : droits, cache, limite, jeu sans `multiplayer_modes`, erreur IGDB. Unitaire :
   extraction du nombre de joueurs. Front : composant de recherche (saisie, résultats, aucun résultat, erreur).
7. `composer gates` et `pnpm gates` verts.

## Tasks / Subtasks

- [ ] **Task 1** - Port `IgdbHttpClientInterface` : recherche enrichie et lecture par id ; client HTTP et double.
- [ ] **Task 2** - Service applicatif de recherche membre avec cache et limite ; contrôleur.
- [ ] **Task 3** - Composant front de recherche IGDB (`features/game-proposals/`), type guards.
- [ ] **Task 4** - Tests et gates.

## Dev Notes

- Existant : `api/src/GameSelection/Application/Port/IgdbHttpClientInterface.php`,
  `Infrastructure/Http/IgdbHttpClient.php` (requête `fields id,name,slug,summary,cover.image_id; search ...`),
  `Infrastructure/Double/StubIgdbHttpClient.php`, `GamePlatformResolver` pour les plateformes.
- Quota IGDB (Twitch) : environ 4 requêtes par seconde pour l'application entière, d'où le cache.
