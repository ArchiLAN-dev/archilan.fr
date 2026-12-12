# archilan.fr - Agent Standards (root)

## Project layout

| Directory    | Stack                                                                   | Standards file        |
|-------------|--------------------------------------------------------------------------|-----------------------|
| `api/`      | Symfony 8.1, PHP ^8.4 (images and CI on 8.5), DDD/CQRS, PHPUnit 13      | `api/CLAUDE.md`       |
| `frontend/` | Next.js 16 App Router, React 19, TypeScript 6, Tailwind 4, TanStack     | `frontend/AGENTS.md`  |
| `deploy/`   | Continuous deployment script pulled by the prod machine (story 33.34)    | -                     |
| `runner/`   | First Python generation service, superseded by the orchestrateur, no longer deployed | -        |
| `packages/` | Only `packages/CLAUDE.md` is tracked; the PHP clients are separate repos | `packages/CLAUDE.md`  |

The source of truth for versions is `api/composer.json`, `frontend/package.json` and the Dockerfiles: when this
table disagrees with them, they win and this table moves.

**Satellite repos, NOT in this repo.** `bridge/`, `orchestrateur/`, `archipelago/` and `packages/*` are gitignored
local clones of separate repositories, with their own history, PRs and gates:
`ArchiLAN-dev/archilan-orchestrateur` (Go), `ArchiLAN-dev/Archipelago-Bridge` (Python),
`ArchiLAN-dev/archilan-archipelago` (Archipelago image), and the PHP clients `archilan-orchestrateur-client`,
`archilan-bridge-client`, `archilan-bridge-client-bundle` (consumed by `api/` through Composer). A change there is a
commit and a PR in that repo, never in this one.

**Read the relevant sub-file before touching code in that layer.**
Claude Code loads a sub-directory `CLAUDE.md` when it works on files there (`frontend/CLAUDE.md` imports
`AGENTS.md`). Do not skip them.

---

## Quality gates - must all pass before any task is marked complete

One command per side, with the same legs as CI (CI invokes the same underlying scripts; since story 33.29 it runs
phpunit on ParaTest, as `composer gates:fast` does):

```
# API (from api/)
composer gates

# Frontend (from frontend/)
pnpm gates
```

What each runs (for reference):

```
# composer gates
vendor/bin/phpstan analyse src tests    → 0 errors (level max + strict-rules)
vendor/bin/php-cs-fixer check           → 0 violations (full dist config: src + tests)
php bin/console app:architecture:ddd    → exit 0
vendor/bin/rector process --dry-run     → exit 0 (hard gate since A5; advisory from 33.13)
php bin/phpunit                         → all tests green, 0 notices/deprecations/warnings

# pnpm gates
pnpm typecheck    → 0 errors
pnpm lint         → 0 errors / 0 warnings
pnpm test         → jest green
pnpm build        → clean build
```

Failing any gate is a **blocker**. Do not mark tasks complete, do not move to the next story.

To run the api suite on an isolated Postgres database (avoids the shared-DB schema race
when anything else touches `archilan_test`): `api/scripts/test-isolated.sh` - see
"Sessions parallèles" below.

**Fast local loop - use this before a PR:** `./scripts/gates.sh` runs both sides at once, with
phpunit on ParaTest (8 workers, `composer gates:fast`): ~2 min against 12+ min for the two
serial commands one after the other (measured 2026-11-02). Same legs and same phpunit runner as CI
(ParaTest since story 33.29; stricter than serial, story 33.26). `--serial` runs phpunit serially
when an order-dependent test is in doubt, `--api` / `--front` run one side. Its databases are
`archilan_test_gates1..8` (`GATES_DB_PREFIX` to change, e.g. one per worktree). The Stop hook
also runs phpunit on ParaTest, on `archilan_test_stophook1..8`.

---

## BMAD workflow - mandatory before any implementation

Every feature or non-trivial change MUST trace to an existing story file in
`_bmad-output/implementation-artifacts/`. No story = no code.

### Before writing implementation code

1. Find the story file: `_bmad-output/implementation-artifacts/<epic>-<story>-<slug>.md`
   (ex: `33-24-infection-timeouts-and-msi-floor.md`)
2. If no story exists, **stop and tell the user** - do not write implementation code.
   Offer to create the story first (using BMAD methods) or ask the user to provide the story.
3. Read the story's Acceptance Criteria and Tasks before touching any file.

### Exemptions (no story required)

- Fixing a failing quality gate (compilation error, test regression, linter violation).
- Adding/fixing tests for existing behaviour.
- Updating documentation, CLAUDE.md, or memory files.
- Refactoring that does not change observable behaviour and is contained within a single layer.

### Quality gates - auto-run on Stop

A Stop hook runs `.claude/quality-gates.sh` automatically at the end of every turn, on the top-level folders
with uncommitted changes. It is a fast subset (api: PHPStan, cs-fixer, PHPUnit on ParaTest, DDD validator - no
Rector; frontend: typecheck and lint - no jest, no build), and it reports rather than blocks.
If a gate fails the hook reports it; **self-correct before the next session ends**.
The hook is not the full gate set: run `composer gates` / `pnpm gates` (or `./scripts/gates.sh`) before a PR.
Never mark a story complete while any gate is red.

---

## Git workflow - Gitflow

### Branch structure

| Branche        | Rôle                                              | Merge vers              |
|----------------|---------------------------------------------------|-------------------------|
| `main`         | Code en production - commits de release seulement | -                       |
| `develop`      | Intégration continue - cible des features         | `main` (via release/PR) |
| `feature/xxx`  | Une story BMAD = une branche                      | `develop`               |
| `hotfix/xxx`   | Correctif urgent sur prod                         | `main` + `develop`      |
| `release/x.y`  | Stabilisation avant mise en prod (optionnel)       | `main` + `develop`      |

### Règles impératives

- **Ne jamais commiter directement sur `main`** - toujours via PR depuis `release/*` ou `hotfix/*`.
- **Ne jamais commiter directement sur `develop`** - toujours via PR depuis `feature/*`.
- Chaque branche `feature/` doit partir de `develop` : `git checkout -b feature/xxx develop`.
- Chaque branche `hotfix/` doit partir de `main` : `git checkout -b hotfix/xxx main`.

### Taille des PR - une PR par story

- **Une story = une branche = une PR.** Ne jamais empiler plusieurs stories dans une même PR, même liées, même
  enchaînées dans une seule session : chaque story part de `develop` (ou de la branche de la story précédente si
  elle en dépend) et ouvre sa propre PR, fusionnée dans l'ordre.
- Contre-exemple à ne pas reproduire : la PR #1103 (« story 54.1 ») embarquait 8 stories, 198 fichiers et
  ~18 800 lignes. Personne ne relit utilement une PR de cette taille, et le dépôt n'a qu'un relecteur.
- Si une story produit à elle seule un diff énorme, c'est un signal pour la découper (nouvelle story) avant de coder,
  pas une raison d'ouvrir une PR géante.
- **Exception : les PR de release** (`release/*` vers `main`) et leur retour vers `develop`, qui regroupent par
  nature des PR déjà relues et fusionnées.

### Langue des commits et des PR

- Messages de commit, titres et descriptions de PR **en français, avec les accents** (« première », « téléchargé »,
  « déclarer en échec »), jamais en français ASCII. Les préfixes conventional commits (`feat`, `fix`, `docs`...) et
  les identifiants de code restent tels quels.
- Exceptions : un dépôt satellite ou un texte destiné à un tiers anglophone (issue upstream, PR vers un projet
  externe) s'écrit dans la langue de ce tiers.
- La règle typographique ci-dessous (pas d'em-dash) s'applique aussi aux commits et aux PR.

### Nommage des branches

```
feature/epic-{N}-story-{M}-{slug-court}   # ex: feature/epic-25-story-1-orchestrateur-apworld
hotfix/{slug-court}                        # ex: hotfix/fix-jwt-expiry
release/{vX.Y.Z}                           # ex: release/v2.1.0
```

### Workflow par type de session

**Feature (cas normal) :**
1. `git checkout -b feature/epic-N-story-M-slug develop`
2. Implémenter la story → quality gates verts
3. `git push -u origin feature/...`
4. Ouvrir une PR vers `develop`

**Hotfix :**
1. `git checkout -b hotfix/slug main`
2. Corriger → quality gates verts
3. PR vers `main` ET cherry-pick / PR vers `develop`

### Sessions parallèles - un worktree par agent

Plusieurs agents/sessions peuvent travailler en parallèle sur ce poste. Par défaut le dépôt n'a qu'un seul working tree : **ne jamais bosser à plusieurs dans le même dossier** - les `git checkout` et `git stash` se télescopent, et le WIP non commité d'un agent « suit » le checkout d'un autre.

**Règle : chaque session parallèle opère dans son propre `git worktree`.**

```bash
./scripts/setup-worktree.sh <name> [branch]
# ex: ./scripts/setup-worktree.sh avatar feature/epic-30-story-27-avatar-upload
```

Le script crée `../archilan-<name>` (working tree + branche isolés) et une base de test Postgres dédiée (`archilan_test_<name>`) via le hook `TEST_TOKEN` de Doctrine. Postgres, Docker, MinIO et les serveurs dev restent **partagés**.

**Pourquoi c'est obligatoire (pas juste conseillé) :** au démarrage de chaque process phpunit,
`BuildSchemaOnceSubscriber` reconstruit tout le schéma (`DROP SCHEMA public CASCADE`), et
`FunctionalTestCase::setUp` vide les tables (`DELETE`, story 33.30) entre les tests. Deux processus phpunit
qui partagent `archilan_test` se détruisent donc toujours mutuellement le schéma en plein run -
c'est la cause racine des mass-failures locales `relation "..." does not exist`. Le passage à un
build par process (story 33.25) a divisé la suite par 3,5 mais n'a rien changé à ce risque :
l'isolation se fait par **nom de base**, pas par le code.

- Avant tout `git checkout` dans un tree partagé : **commit ou stash *nommé* d'abord**.
- Fin de session : `git worktree remove ../archilan-<name>`.
- Options du script (`--base`, `--no-frontend`, `--help`) : voir son en-tête.
- Run isolé ponctuel **sans worktree** (single tree) : `api/scripts/test-isolated.sh [name]` -
  exporte `TEST_TOKEN` pour le process seulement (n'écrit pas `.env.test.local`) et lance la
  suite complète sur `archilan_test_<name>`.

---

## Releases

Weekly release train since v1.0.0: prepared Monday 20:00 Paris by a scheduled routine (PR `release/*` to `main`,
never merged by it), shipped Tuesday on Jean's go, frozen 4 days before an event. Full procedure:
`docs/processus-de-release.md`.

---

## Cross-cutting rules

### No side effects at boundaries

- Domain entities: pure methods only. No logger, no dispatcher, no HTTP, no DB calls inside a domain method.
- React components: pure render functions. No mutation of external state during render.
- Handlers / Application services: one unit of work = one DB transaction. Side effects (emails, events, realtime) dispatched **after** the transaction commits, never inside.

### Dependency direction

```
Domain ← Application ← Infrastructure
                     ← Presentation
```

- Lower layers never import higher layers.
- Domain imports nothing from the project (only PHP stdlib and framework-agnostic libraries).
- Presentation only calls Application services - never Domain entities directly, never DB infrastructure.

### No magic, no global state

- No static mutable properties anywhere.
- No `$_SESSION`, no `$_GLOBALS`, no Symfony container accessed at runtime (only constructor injection).
- No `date()`, `time()`, `rand()` in domain or application logic - inject a `ClockInterface` or pass as parameter.

### Naming that communicates intent

- Commands (writes): verb + noun - `RegisterUser`, `MarkSlotReleased`, `PublishEvent`
- Queries (reads): noun + context - `PlayerProfileQuery`, `LeaderboardQuery`, `PublicEventCatalog`
- Events: past tense - `UserRegistered`, `SessionFinished`
- DTOs: suffix `DTO` or named record - `LeaderboardEntryDTO`

### Typography - never use em-dashes

- Never use em-dashes (`—`) or en-dashes (`–`) anywhere: code, comments, markdown docs, commit messages, PR bodies, chat. Use a plain hyphen `-` (spaced ` - ` between clauses) or rephrase.
- Local editor tooling normalizes em-dashes to hyphens, producing noisy repo-wide churn diffs. Emitting hyphens only keeps diffs clean.
