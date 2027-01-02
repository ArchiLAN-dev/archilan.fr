# Story 9.61: le YAML du joueur part tel quel au générateur

**Status:** done
**Epic:** 9 - Sélection des jeux et YAML
**Date:** 2026-12-12
**Origine :** Jean le 2026-12-12 : deux slots NSMBW (`masterkafey_N`, `omicro_NSMBW`) passent la validation seule
mais font échouer la génération du groupe sur `TypeError: sequence item 0: expected str instance, int found`.

## Story

En tant qu'organisateur d'une partie,
je veux que le générateur lise exactement le YAML que le joueur a validé,
afin qu'un slot qui passe seul ne fasse pas échouer la génération du groupe.

## Contexte

- La validation seule (`startSlotPreflight`) envoie le texte brut. La configuration d'une session
  (`RunnerGateway::configureSession`) le reparsait en tableaux PHP puis le réécrivait (`PlayerYaml::toYamlString()`),
  seulement pour imposer le nom du slot.
- PHP convertit une clé de tableau `'1'` en entier : `starcoin_requirement_world_unlock: {'1': 0, ...}` (NSMBW) partait
  en `{1: 0, ...}`. `VerifyKeys.verify_keys()` d'Archipelago y voit des clés inconnues et plante en les joignant
  (`', '.join(extra)` sur des int), d'où le `TypeError` qui masque le vrai message.
- Quatrième bug de la même réécriture : liste vide devenue `{}` (Starcraft 2, v0.20.3), `352e9` devenu flottant
  (Beat Saber), pondération clé `0` devenue séquence (Silksong, #1226). Chaque fois une rustine de plus.

## Acceptance Criteria

1. Le YAML envoyé à l'orchestrateur à la configuration est le texte du joueur, octet pour octet, à l'exception de la
   ligne `name:` de premier niveau, remplacée par le nom du slot (ajoutée si absente, après un `---` initial).
2. Un BOM UTF-8 initial est retiré ; les fins de ligne CRLF sont conservées.
3. Un YAML sans `game:` résoluble est toujours refusé avant l'orchestrateur ; un YAML que Symfony ne sait pas lire
   (clé flottante `0.5: 50`) mais qui nomme son jeu passe.
4. Client `archilan/orchestrateur-client` v1.21.0 : `ConfigureSlot::fromRawYaml()` ; `fromYaml()` inchangé.
5. Tests de non-régression sur les quatre cas historiques (NSMBW, Starcraft 2, Beat Saber, Silksong) ;
   `composer gates` vert.

## Tasks / Subtasks

- [x] Client : `ConfigureSlot::fromRawYaml()`, test, version 1.21.0 (PR client #25, tag v1.21.0) (AC 4)
- [x] `RunnerGateway::buildPlayerYaml()` renvoie le texte avec le nom forcé ; suppression de `quoteExponentScalars`,
  `preserveEmptyMappings` et `RawOptionValue` (AC 1, 2, 3)
- [x] `RunnerGatewayPlayerYamlTest` remplace les trois tests d'aller-retour (AC 5)
- [x] Gates

## Notes

- Effet de bord voulu : les blocs de premier niveau que la réécriture supprimait (`requires`, `description`,
  `triggers`) arrivent désormais au générateur, comme en validation seule. Un `requires.version` supérieur à la
  version d'Archipelago fait donc échouer la génération, au lieu d'être ignoré ; c'était déjà le cas en validation
  seule.

### Review Findings

Relecture du 2027-01-02 (après livraison en v1.3.3).

- [x] [Review][Patch] Un YAML à plusieurs documents devenait plusieurs joueurs dans un slot (Symfony refuse le flux, le
  repli sur `game:` le laissait passer) : refusé à la configuration [api/src/Sessions/Infrastructure/Http/RunnerGateway.php]
- [x] [Review][Patch] Clé `name :`, `'name':` ou `"name":` non reconnue : une seconde ligne `name:` était ajoutée et
  PyYAML gardait celle du joueur [RunnerGateway.php]
- [x] [Review][Patch] Valeur de `name:` sur plusieurs lignes (`name: |`, mapping pondéré) : les lignes indentées
  restaient sous le nom forcé et le fichier devenait invalide [RunnerGateway.php]
- [x] [Review][Patch] Ligne `name:` ajoutée en `\n` dans un fichier CRLF (AC 2) [RunnerGateway.php]
- [x] [Review][Patch] Commentaire ou directive avant le `---` : la ligne ajoutée ouvrait un document à part [RunnerGateway.php]
- [x] [Review][Patch] Le test principal calculait le résultat attendu avec la regex testée [api/tests/Unit/Sessions/RunnerGatewayPlayerYamlTest.php]
- [x] [Review][Defer] `game:` pondéré (`game: {A: 1, B: 1}`) refusé - deferred, pre-existing
- [x] [Review][Defer] Accolades dans un nom de slot réécrites par Archipelago (`{player}`, `{number}`) - deferred, pre-existing

## Dev Agent Record

### File List

- `api/src/Sessions/Infrastructure/Http/RunnerGateway.php`
- `api/src/Sessions/Infrastructure/Http/RawOptionValue.php` (supprimé)
- `api/tests/Unit/Sessions/RunnerGatewayPlayerYamlTest.php` (nouveau)
- `api/tests/Unit/Sessions/RunnerGatewayEmptyCollectionsTest.php`, `RunnerGatewayExponentScalarsTest.php`,
  `RunnerGatewayIntegerKeyedMappingsTest.php` (supprimés, cas repris dans le nouveau test)
- `api/composer.json`, `api/composer.lock` (client 1.21.0)
- `CHANGELOG.md`, `frontend/package.json` (v1.3.3)
