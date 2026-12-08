# Story 57.2 - Recherche IGDB pour les inscrits

**Status:** review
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

- [x] **Task 1** - Port `IgdbHttpClientInterface` : recherche enrichie et lecture par id ; client HTTP et double.
- [x] **Task 2** - Service applicatif de recherche membre avec cache et limite ; contrôleur.
- [x] **Task 3** - Composant front de recherche IGDB (`features/game-proposals/`), type guards.
- [x] **Task 4** - Tests et gates.

## Dev Notes

- Existant : `api/src/GameSelection/Application/Port/IgdbHttpClientInterface.php`,
  `Infrastructure/Http/IgdbHttpClient.php` (requête `fields id,name,slug,summary,cover.image_id; search ...`),
  `Infrastructure/Double/StubIgdbHttpClient.php`, `GamePlatformResolver` pour les plateformes.
- Quota IGDB (Twitch) : environ 4 requêtes par seconde pour l'application entière, d'où le cache.

## Dev Agent Record

### Implémentation

- **Port** : `IgdbHttpClientInterface::searchGameCards()` et `fetchGameCard()` rendent des `IgdbGameCard`
  (`Application/Support`). Une seule requête IGDB par recherche (`multiplayer_modes.*max` et `platforms.name` en
  champs étendus). Joueurs = le plus grand des modes, coop compris ; `null` sans mode multijoueur. La recherche admin
  (`searchGames`) ne change pas.
- **Requête** : `MemberIgdbSearch` normalise la requête (minuscules, espaces réduits, 100 caractères), la garde un
  jour dans le pool `igdb_search.cache` (ArrayAdapter en test). Seule une recherche absente du cache consomme le quota
  (`igdb_member_search` : 20 par minute, port `IgdbSearchQuotaInterface`) et atteint IGDB. Un quota épuisé n'est pas
  mis en cache.
- **Route** : `GET /api/v1/igdb/search?q=` pour tout compte connecté (pas d'exigence d'adhésion). 422
  `igdb_query_too_short`, 429 `igdb_search_limited`, 502 `igdb_unavailable` (avec log), jamais de 500.
- **Front** : `features/game-proposals/` : `fetchIgdbSearch`, type guard `isIgdbGameCard`, `playersLabel`, composant
  `IgdbGameSearch` (attente de saisie de 350 ms, `actionLabel` / `onPick` pour 57.3). Le hook `useDebouncedValue` sort
  du catalogue des jeux vers `lib/use-debounced-value.ts`.

### Tests

- API : `IgdbHttpClientTest` (carte, joueurs, requête unique et échappement via `MockHttpClient`),
  `MemberIgdbSearchTest` (normalisation, cache, quota, panne), `MemberIgdbSearchApiTest` (401, 422, données, cache,
  429, 502).
- Front : `game-proposals-api.test.ts`, `igdb-game-search.test.tsx`.
- `./scripts/gates.sh` vert.
