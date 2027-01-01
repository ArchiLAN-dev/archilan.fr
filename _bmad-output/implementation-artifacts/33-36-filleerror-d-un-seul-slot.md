# Story 33.36: Un FillError imputable à un seul slot est une erreur de joueur

**Status:** done
**Epic:** 33 - Nettoyage et standards
**Date:** 2027-01-01
**Origine :** passe Bugsink du 2027-01-01, problème API-4 (`session.crash.failed`), événement du 2026-12-27
(session `47ede0ecca25d248cdbed9a2acc7baf0`, v1.3.3). Suite directe de la story 33.35.

## Story

En tant que joueur dont la génération échoue à cause de mes propres options,
je veux que l'échec me soit attribué avec une explication lisible,
afin de savoir que c'est mon YAML à corriger ; et en tant qu'administrateur, je veux que ce cas ne remonte plus
dans Bugsink comme une erreur de l'application.

## Contexte

Depuis la 33.35, `SessionLifecycleManager` journalise `session.crash.failed` en WARNING quand au moins un finding
du `GenerationFailureParser` désigne un slot, et en ERROR sinon. Les `OptionError` levés dans un hook de world sont
attribués (marqueur « Exception in ... for player N, named X. »), mais un `FillError` ne l'est jamais : il est levé
par `Fill.py`, hors de tout world, et l'enregistrement `###ARCHILAN-FAILURE###` n'a pas de champ `slot`.

Cas réel (27/12), enregistrement du générateur (message de 1 201 caractères, complet) :

```
###ARCHILAN-FAILURE### {"type": "FillError", "message": "No more spots to place 6 items. Remaining locations are
invalid. Unplaced items: Westbrook Access Token (Player 2), Santo Domingo Access Token (Player 2), ... Badlands
Access Token (Player 2) Unfilled locations: Gig: Psychofan (nova54_C2), Gig: A Shrine Defiled (nova54_C2), ...,
Main - The Space in Between (nova54_C2)"}
```

Tous les objets non placés sont au joueur 2, tous les emplacements restants sont au slot `nova54_C2` : ce sont les
options de ce slot (un Cyberpunk où seule la victoire a été placée) qui ne laissent pas de place à ses objets. Le
finding sort pourtant sans slot : ERROR dans Bugsink, aucun joueur prévenu, rien envoyé à la santé des apworlds.

Formats Archipelago, à connaître :
- un **emplacement** s'affiche `Nom (nom du slot)` (`Location.__str__`) ;
- un **objet non placé** n'a pas d'emplacement, il s'affiche `Nom (Player N)` : le numéro seul, pas le nom.

## Critères d'acceptation

1. **Attribution.** Pour un `FillError` venu de l'enregistrement du générateur, sans champ `slot`, dont le message
   contient `Unfilled locations:` : si **tous** les emplacements listés se terminent par le même `(nom)` et que
   **tous** les objets listés sous `Unplaced items:` portent le même `(Player N)`, le finding porte ce nom de slot.
   Le nom est pris dans la dernière parenthèse de chaque entrée (un nom d'emplacement peut contenir ses propres
   parenthèses). Le numéro de joueur n'est pas traduit en nom (le parser ne connaît pas la session) : il sert
   seulement à vérifier que les objets viennent d'un seul joueur.
2. **Pas d'attribution douteuse.** Plusieurs slots parmi les emplacements, plusieurs numéros parmi les objets, une
   liste vide ou illisible, un message tronqué qui ne laisse lire aucune entrée complète : comportement inchangé,
   finding sans slot. Le cas d'un emplacement final coupé sans parenthèse fermante ignore cette entrée et décide sur
   les entrées complètes, s'il en reste au moins une.
3. **Message pour le joueur.** Un `FillError` attribué donne un message en français, par exemple : « Les options de
   ce slot ne laissent pas assez de place à ses propres objets : 6 objets n'ont pas trouvé d'emplacement. Réduis les
   objets ajoutés ou ouvre plus d'emplacements dans ton YAML. », suivi du détail technique d'origine mis en forme
   par `formatMessage` ; le tout reste borné à `MAX_MESSAGE_LENGTH`. Le nombre vient de « No more spots to place N
   items » ; s'il manque, la phrase s'écrit sans nombre.
4. **Journalisation.** Avec ce finding attribué, `session.crash.failed` part en WARNING (règle de la 33.35,
   inchangée). Un `FillError` non attribué reste en ERROR.
5. **Effets en aval, sans code en plus.** Le joueur du slot reçoit la notification d'échec
   (`NotifyGenerationFailureJobHandler`) et le slot part à la santé des apworlds
   (`ReportGenerationFailureToApworldHealthHandler`), qui reste seule juge d'une faute de l'apworld. Aucun changement
   dans ces handlers, ni dans l'image archipelago, ni dans l'orchestrateur.
6. **Rien d'autre ne bouge.** Les autres types d'erreur, les findings déjà attribués et l'enregistrement qui porte un
   `slot` gardent leur comportement ; tous les tests existants de `GenerationFailureParserTest` passent tels quels.

## Tâches

- [x] Parser (AC 1, 2, 3, 6) : dans `GenerationFailureParser::structuredFinding()`, quand `type` vaut `FillError`
      et `slot` est absent, chercher le slot unique et construire le message joueur. Fonctions privées dédiées
      (extraction des deux listes, dernière parenthèse de chaque entrée, nombre d'objets).
- [x] Tests unitaires du parser (AC 1, 2, 3, 6) dans `tests/Unit/Sessions/GenerationFailureParserTest.php` :
  - [x] le cas réel du 27/12 (fixture tirée de l'événement, réduite si besoin mais au même format) : slot
        `nova54_C2`, message français avec « 6 objets » ;
  - [x] emplacements de deux slots : pas de slot ;
  - [x] objets de deux joueurs : pas de slot ;
  - [x] nom d'emplacement avec ses propres parenthèses (`Chest (Upper) (Alice)`) : slot `Alice` ;
  - [x] liste finale tronquée sans parenthèse fermante : décision sur les entrées complètes ;
  - [x] `FillError` sans « Unfilled locations: » (les fixtures existantes) : inchangé ;
  - [x] enregistrement avec `slot` : ce slot gagne, message inchangé.
- [x] Test du niveau de log (AC 4) : un crash avec ce `FillError` attribué journalise en WARNING (suivre les tests
      existants de la 33.35 sur `session.crash.failed`).
- [x] Gates : `./scripts/gates.sh --api`.

### Review Findings

Relecture du 2027-01-01 (trois relecteurs : aveugle, cas limites, critères d'acceptation), corrigée dans la PR de
revue de la story.

- [x] [Review][Patch] L'enregistrement de l'image est coupé à 1200 caractères : sur le cas réel, 24 des 147
      emplacements vides seulement. Une liste coupée peut cacher un autre slot ; seule une liste complète (qui va
      jusqu'à la section « Already placed ») compte désormais, lue d'abord dans la trace Python, entière
      [api/src/Sessions/Application/Support/GenerationFailureParser.php]
- [x] [Review][Patch] La section « Already placed » de Fill.py (Archipelago 0.6.8) était lue comme des emplacements
      vides [api/src/Sessions/Application/Support/GenerationFailureParser.php]
- [x] [Review][Patch] Le niveau WARNING ne vaut que pour un slot connu de la session (un nom de slot avec ses
      propres parenthèses donnait un slot fantôme) [api/src/Sessions/Application/Service/SessionLifecycleManager.php]
- [x] [Review][Defer] Le numéro `Player N` des objets n'est pas recoupé avec le slot des emplacements - deferred,
      cas rare (règles d'objets croisées entre mondes), à reprendre sur un cas réel

## Dev Notes

- Fichier principal : `api/src/Sessions/Application/Support/GenerationFailureParser.php`. `structuredFinding()` lit
  l'enregistrement (`failureRecord()`) ; `parse()` complète `slotName` avec le premier finding texte s'il manque,
  et pour un `FillError` il n'y en a pas. Garder l'ordre : `slot` de l'enregistrement, puis attribution `FillError`,
  puis finding texte.
- Le message de l'enregistrement est sur une seule ligne, les deux listes sont séparées par `, `. Découper sur
  `Unplaced items:` et `Unfilled locations:`, puis extraire la dernière parenthèse de chaque entrée avec une regex du
  type `/\(([^()]+)\)(?=, |\s*$)/` appliquée à chaque section. Un nom d'emplacement qui contiendrait `, ` après une
  parenthèse ferait apparaître un faux slot : l'attribution tombe alors, ce qui est le comportement sûr.
- `formatMessage()` replie les longues listes entre crochets, pas celles-ci (pas de crochets) : c'est la borne de
  500 caractères qui coupe. Placer la phrase française en tête pour qu'elle survive à la coupe.
- Niveau de log : `SessionLifecycleManager::recordCrash()` (bloc « Story 33.35 ») ne change pas.
- Tests : unitaires purs pour le parser (AC-T1). Pour le niveau de log, réutiliser le test de la 33.35 qui vérifie
  WARNING / ERROR sur `session.crash.failed` (`tests/Unit/Sessions/SessionLifecycleManagerRecordCrashTest.php`).
- Pas de migration, pas de front : le panneau d'échec et la notification affichent déjà `message` et `slotName`.

### Références

- `api/src/Sessions/Application/Support/GenerationFailureParser.php` (`structuredFinding`, `formatMessage`).
- `api/src/Sessions/Application/Service/SessionLifecycleManager.php`, bloc « Story 33.35 ».
- `api/src/Sessions/Application/Handler/NotifyGenerationFailureJobHandler.php`,
  `ReportGenerationFailureToApworldHealthHandler.php`.
- Story 33.35 (`33-35-robustesse-des-appels-sortants.md`), story 9.40 (attribution), story 9.43 (enregistrement).

## Dev Agent Record

### Agent Model Used

Claude Opus 5.5 (claude-opus-5-5)

### Debug Log References

- Parser lancé sur le texte réel du 27/12 avant le correctif : un finding, `slotName` null.
- `./scripts/gates.sh --api` vert (1 min 35).

### Completion Notes List

- L'attribution vit dans `structuredFinding()`, après le `slot` de l'enregistrement et avant l'attribution texte de
  `parse()` : un `FillError` attribué l'emporte donc sur un marqueur « for player N » trouvé plus haut dans le log.
- Le message joueur met la phrase française en tête puis « Détail : » et le message d'origine, le tout borné par
  `formatMessage()` : sur le cas réel, la phrase survit entière à la coupe des 500 caractères.
- Une liste dont une entrée contiendrait `, ` après une parenthèse fait apparaître un second « slot » : l'attribution
  tombe, c'est le repli voulu (AC 2).
- `SessionLifecycleManager` et les deux handlers en aval n'ont pas changé (AC 4, 5).

### File List

- `api/src/Sessions/Application/Support/GenerationFailureParser.php`
- `api/tests/Unit/Sessions/GenerationFailureParserTest.php`
- `api/tests/Unit/Sessions/SessionLifecycleManagerRecordCrashTest.php`
- `_bmad-output/implementation-artifacts/33-36-filleerror-d-un-seul-slot.md`
