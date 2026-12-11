# API - PHP / Symfony / DDD Standards

## Quality gates (non-negotiable)

```bash
composer gates   # runs the five gates below - same legs as CI (CI runs phpunit on ParaTest, story 33.29)
```

What it runs, in order:

```bash
vendor/bin/phpstan analyse src tests   # level max + strict-rules - 0 errors
vendor/bin/php-cs-fixer check          # @Symfony ruleset, full dist config (src + tests) - 0 violations
php bin/console app:architecture:ddd   # exit 0 - no layer violations
vendor/bin/rector process --dry-run    # exit 0 - no pending mechanical modernisation
php bin/phpunit                        # all suites green - 0 notices/deprecations/warnings
```

Run all five (`composer gates`) before marking any task complete. Fix failures immediately; never skip with `--no-verify` or suppression annotations. Note the cs-fixer gate covers **src and tests** - passing `src` as a path argument narrows it and lets test-file violations through that CI will reject.

**Rector is a HARD gate** since story A5 (conservative PHP-level sets; **migrations** skipped - the
Sessions freeze was lifted in 33.20). It was advisory from 33.13 until the baseline proved it stays
clean between stories, which 33.14 and 33.20 finished making true. After applying Rector diffs, always
run cs-fixer before committing (Rector output is not @Symfony-styled).

**Zero PHPUnit notices is a validation prerequisite.** `phpunit.xml.dist` sets `failOnNotice`,
`failOnDeprecation` and `failOnWarning` to `true`, so any notice/deprecation/warning makes
`php bin/phpunit` exit non-zero - the gate is red even if every test "passes". The display
(`OK, but there were issues!`) is **not** a pass. Capture the exact message with
`php bin/phpunit --log-events-text php://stdout` and fix the root cause, e.g.:

- *"No expectations were configured for the mock object … consider a test stub"* → the mock has no
  `->expects(...)`; replace `createMock(X::class)` with `createStub(X::class)` (a stub for pure
  return-value fakes, a mock only when you assert calls). Never silence it with
  `#[AllowMockObjectsWithoutExpectations]`.

---

## This file is gated

`tests/Unit/Shared/StandardsDocsMatchToolingTest.php` runs in `composer gates` and **fails the build**
when this document drifts from the tooling it describes. It checks what is mechanically checkable:

- every validator symbol cited here (`DddArchitectureValidator::` + a name) **exists** on the class;
- the "authoritative" context list below **equals** `DddArchitectureValidator::CONTEXTS`;
- the "What it runs, in order" block above lists **exactly** the legs `composer gates` really runs.

Write the first bullet's pattern without a matchable placeholder: a rule that scans raw text will
match its own documentation (the trap stories 33.13/33.15/33.17 each fell into).

Epic 33 existed to stop the docs lying about the tooling, and still ended with this file citing a
constant story 33.20 had deleted - because a doc has nothing that fails when it goes stale. Now it does
(epic-33 retro, action A1). The prose claims it cannot check (which kind belongs in which sub-folder)
stay reviewer-enforced: **when this file and the code disagree, the code wins and this file moves.**

---

## DDD layer rules

### Bounded contexts

Every PHP class lives under `src/{Context}/{Layer}/`. Known contexts (authoritative list: `DddArchitectureValidator::CONTEXTS`):

`Identity` · `Events` · `Registrations` · `GameSelection` · `Content` · `Payments` · `Realtime` · `Communications` · `Legal` · `Sessions` · `PersonalRuns` · `CatalogSync` · `Streaming` · `Membership` · `WeeklyRuns` · `SessionConfig` · `Community` · `Wallet` · `Notes` · `Surveys` · `Trackers` · `GameProposals` · `Shared`

Adding a new context requires: (1) create the four layer directories, (2) add to `DddArchitectureValidator::CONTEXTS`, (3) add Domain exclusion to `services.yaml`, (4) add Doctrine mapping if the domain contains entities.

### Domain layer (`Domain/`)

**AC-D1:** Domain classes MUST NOT import any Symfony component (`Symfony\Component\*`, `Symfony\Contracts\*`).  
**AC-D2:** Domain classes MUST NOT import Application, Infrastructure, or Presentation classes from the same or another context.  
**AC-D3:** Domain methods MUST be pure - no HTTP calls, no DB access, no logging, no clock reads, no randomness. Pass all external values as parameters.  
**AC-D4:** Aggregates are `final` classes. Value objects are `final readonly` classes.  
**AC-D5:** No public setters on aggregates. State changes happen only through named business methods (`markAsReleased()`, `publish()`, `cancel()`…).  
**AC-D6:** ORM annotations (`#[ORM\Entity]`, `#[ORM\Column]`, etc.) are allowed **only** in Domain entities - never in Application or Presentation.

### Application layer (`Application/`)

**AC-A1:** Application services are `final` - no extension, no inheritance hierarchies.  
**AC-A2:** Application services MUST NOT inject `EntityManagerInterface` or `Connection`. All entity operations go through **repository interfaces** defined in Domain (`{Entity}RepositoryInterface`). All DTO/read queries go through **query interfaces** defined in Application (`{Name}QueryInterface`). Infrastructure classes implement these interfaces using DBAL QueryBuilder (for queries) or Doctrine ORM (for repositories).  
**AC-A3:** Command services (writes, `Application/Command/`) return `void`, a `final readonly` result record, or an enum - **never a raw `array`**, with no escape hatch (epic 35 Stage 2, enforced on public methods by `DddArchitectureValidator::validateCommandArrayReturns`; a command's result record/outcome enum is colocated in `Application/Command/`). Mixed read+write **service** facades (`Application/Service/`) may still return the `['found' => ..., 'errors' => ..., 'data' => ...]` outcome contract consumed by controllers. Query services (reads) return typed DTOs or PHP arrays. **No public Application method ever returns a raw Doctrine entity** - enforced by `DddArchitectureValidator::validateApplicationEntityReturns` (story 33.17; the auth resolvers handing `User` to Symfony security are the named allowlist). Epic 35 kept Stage 3 (commands return `void`, responses built by a separate query) deferred - the fully-typed record + one Application call is the intended end-state, not void-command + query.  
**AC-A4:** A command service performs exactly one unit of work. Side effects after the DB commit (emails via Messenger, Mercure publishes) are dispatched asynchronously - never inline before `flush()`.  
**AC-A5:** No `new` on infrastructure dependencies inside Application. Always inject the interface (`RunnerGatewayInterface`, `MinioStorageInterface`, etc.).  
**AC-A6:** No HTTP responses, no `Request`, no `Response` in Application classes.

### Infrastructure layer (`Infrastructure/`)

**AC-I1:** All external calls (HTTP clients, file system, Docker socket, MinIO, Twitch API) live here.  
**AC-I2:** Infrastructure implements interfaces defined in Application or Shared. The concrete class is never referenced by Application code.  
**AC-I3:** Null/stub implementations for testing live in `Infrastructure/` (e.g. `NullRunnerGateway`, `StubIgdbHttpClient`). They are registered only in `when@test` in `services.yaml`.

### Presentation layer (`Controllers/`)

**AC-P1:** Controllers MUST NOT inject `EntityManagerInterface` or `Doctrine\DBAL\Connection`.  
**AC-P2:** Controllers MUST NOT call: `fetchAllAssociative`, `fetchOne`, `executeQuery`, `createQueryBuilder`, `createQuery`, `getRepository`, `createNativeQuery`.  
**AC-P3:** Controllers MUST NOT contain business logic. The pattern is exactly: deserialize request → validate input → call Application service → serialize response.  
**AC-P4:** A controller action MUST have at most one Application service call (one read query OR one command). If more are needed, extract a facade service in Application.  
**AC-P5:** Return types are always `JsonResponse`. No template rendering in API controllers.

---

## CQRS naming and layer sub-folder taxonomy

| Type | Naming | Returns | Lives in |
|---|---|---|---|
| Command service | `VerbNoun` (`RegisterUser`, `PublishEvent`) | `void` | `Application/Command/` |
| Query service | `NounContext` (`PlayerProfileQuery`, `LeaderboardQuery`) | typed DTO / array | `Application/Query/` |
| Read DTO / `{Name}QueryInterface` | - | - | `Application/Query/` (a DTO lives with its query) |
| Message (async) | `VerbNounJob` or `VerbNounMessage` | - | `Application/Message/` |
| Message handler | same name + `Handler` suffix | `void` | `Application/Handler/` |
| Application exception | `*Exception` | - | `Application/Exception/` |
| Domain exception | `*Exception` | - | `Domain/Exception/` |
| Orchestration service / mixed read+write facade | `NounService` / facade | mixed | `Application/Service/` |

**Colocation rule:** a query's input filters and result records live in `Application/Query/`
with the query; a command's result record lives in `Application/Command/` with the command.
Ports abstracting a command (`ActivateMembershipInterface`...) follow the flat-port rule below,
not their implementation.

**`Application/Service/`** holds the concrete application services that are neither a pure
command nor a pure query: mixed read+write facades (`FriendshipService`, `AdminGameLibrary`,
`AdminEventDrafts`...), and orchestration/facade services (mailer, media upload, publisher,
auth/config resolvers). This keeps only ports, cross-cutting helpers, config holders and DTOs
directly under `Application/`. There is no validator rule for `Service/` (a service has no
name suffix a text check can key on) - it is a documented convention, not a gated one.

**No flat files (story 33.11): every class sits in a kind sub-folder of its layer.**

| Layer | Sub-folders |
|---|---|
| `Domain/` | `Entity/` (`#[ORM\Entity]`), `ValueObject/` (final readonly, no ORM), `Enum/`, `Repository/` (`*RepositoryInterface`), `Service/` (pure domain logic), `Exception/` |
| `Application/` | `Command/ Query/ Service/ Message/ Handler/ Exception/ Email/` + `Port/` (infra-facing interfaces, gateways, `Notifier`) + `Support/` (helpers, factories, crypto, resolvers, normalizers, builders, providers, config holders, free DTOs) |
| `Infrastructure/` | `Doctrine/` (`Doctrine*Repository`), `Dbal/` (`Dbal*Query`), `Http/` (clients + `ApiAccessGuard`), `Console/`, `Double/` (`Null*`/`Stub*`/`Spy*`, `when@test`), `Exception/` (infra exceptions), `Adapter/` (remaining port impls: gateways, providers, triggers, resolvers, generators, voter, storage) |
| `Presentation/` | `Controller/` (all controllers; `Controller/Admin/` where an admin split exists), `Command/` (console), `Support/` (controller traits), `Request/` (request/webhook DTOs) |

Doctrine mapping targets `Domain/Entity/` (prefix `App\{Context}\Domain\Entity`).

**Every context is migrated (story 33.20 was the last - Sessions). There is no per-context escape
hatch: `UNMIGRATED_TAXONOMY_CONTEXTS` no longer exists.**

**What the validator actually gates** (do not over-trust this table - the rest is reviewer-enforced
convention):

| Gated by `app:architecture:ddd` | NOT gated (convention only) |
|---|---|
| no `.php` directly in a layer folder (catch-all) | `*Controller` → `Presentation/Controller/` |
| `*QueryInterface` → `Application/Query/` | `Doctrine*` → `Infrastructure/Doctrine/` |
| `*Exception` → `{Domain,Application}/Exception/` | `Dbal*` → `Infrastructure/Dbal/` |
| Doctrine mapping prefix → `Domain\Entity` | `Null*`/`Stub*`/`Spy*` → `Infrastructure/Double/` |
| | `*RepositoryInterface` → `Domain/Repository/` (only the *layer* is gated) |

**Carve-out:** the 4 `Community\Domain` classes imported by merged migrations
(`DefaultAchievementDefinitions`, `AchievementMetricCatalog`, `AchievementOperator`,
`AchievementRuleGroup`) keep their current FQCN - merged migrations are immutable.

---

## PHPStan rules (level max)

- Never cast `mixed` directly: `(string) $mixed` → **banned**. Use `is_string()` narrowing.
- `fetchAllAssociative()` returns `list<array<string, mixed>>` - always narrow each column before use.
- `fetchOne()` returns `mixed` (or `false`) - always `false !== $result` before use.
- Null-check all `->find()`, `->findOneBy()` results before accessing methods.
- `array_keys()` on a `list<T>` already returns a `list<int>` - `array_values()` is redundant, PHPStan flags it.

---

## CS Fixer rules (@Symfony preset)

- String comparisons: Yoda style - `null === $x`, `'' !== $slug`, `true === $flag`.
- PHPUnit method names in camelCase (`php_unit_method_casing`) - see AC-T5.
- No trailing whitespace, Unix line endings.
- Single blank line between methods; no extra blank line before closing brace.

Project convention, NOT enforced by the preset (the risky `declare_strict_types` fixer is not enabled):

- `declare(strict_types=1)` at the top of every file. Add it to every new file; cs-fixer will not do it for you.

---

## Testing standards

### Unit tests

**AC-T1:** Unit tests extend `PHPUnit\Framework\TestCase` - no Symfony kernel, no DB.  
**AC-T2:** Construct domain entities directly (no factory mocks needed - they're plain PHP).  
**AC-T3:** Application services are unit-tested by injecting interface mocks (`$this->createMock(RunnerGatewayInterface::class)`).  
**AC-T4:** One test class per domain class. File: `tests/Unit/{Context}/{ClassName}Test.php`.  
**AC-T5:** Test method names: camelCase, `test{Scenario}{ExpectedOutcome}` - e.g. `testMarkAsReleasedSetsFlag`, `testMarkAsReleasedIsNoOpWhenGoalAlreadyReached`. Underscores are rejected by `php_unit_method_casing` (camel_case, part of the enforced @Symfony cs-fixer preset) - a snake_case name passes nothing locally or in CI.

### Functional tests

**AC-T6:** Functional tests extend `Symfony\Bundle\FrameworkBundle\Test\WebTestCase`.  
**AC-T7:** The schema is built **once per phpunit process**, with every mapped entity, by `BuildSchemaOnceSubscriber` (registered as a PHPUnit extension in `phpunit.xml.dist`). A test class never declares an entity subset and never calls `SchemaTool` itself.  
**AC-T8:** `FunctionalTestCase::setUp()` wipes rows only: a `DELETE` per table under `session_replication_role = replica` (foreign keys skipped), then `setval` on the used sequences, so each test still starts from an empty database with reset sequences. Rebuilding the schema per test cost ~420 ms x 1029 tests, ~55% of the suite (story 33.25). Do not reintroduce a per-test `createSchema`, nor `TRUNCATE`: it gives every table a new file, and one ParaTest pass left ~780,000 files and an 8-minute checkpoint behind (story 33.30).  
**AC-T9:** No `$this->markTestSkipped()` unless the feature is explicitly behind a feature flag.  
**AC-T10:** Assert HTTP status codes explicitly before asserting body content.

**Fast local loop (story 33.26):** `composer test:parallel` runs the suite on 8 ParaTest workers -
~33 s for the 1814 tests of the time, against ~2 min 20 serial (measured in story 33.26; the suite
has since grown past 4,000 tests). Override with
`composer test:parallel -- --processes=16`. Each worker gets its own database
(`archilan_test1`..`archilan_test8`, created automatically on first use); those databases persisting
between runs is normal. **CI runs `test:parallel`** since story 33.29 (PRs without coverage, pushes to
`develop`/`main` with coverage and its 65 % floor). `composer test` and `composer gates` stay serial: the
reference run when an order-dependent test is in doubt. `composer gates:fast` is `composer gates` with
`test:parallel` as its last leg, the same legs CI runs; root `./scripts/gates.sh` runs it next to
`pnpm gates`.

**Two parallel runs at once:** ParaTest sets `TEST_TOKEN` itself (1..N), so two parallel runs would
share `archilan_test1..8` and destroy each other's schema. `TEST_DB_PREFIX` namespaces a whole run:
the database is `archilan_test<TEST_DB_PREFIX><TEST_TOKEN>` (`TEST_DB_PREFIX=_x` gives
`archilan_test_x1..8`). `scripts/gates.sh` uses `_gates`, the Stop hook `_stophook`.

**Parallel sessions:** the test DB name is `archilan_test<TEST_TOKEN>` (Doctrine `dbname_suffix`). Parallel agents **must** isolate per worktree with `TEST_TOKEN` in `api/.env.test.local` - handled automatically by `scripts/setup-worktree.sh`. Full flow and rationale (why a shared DB causes the `relation "..." does not exist` mass-failures): root `CLAUDE.md` → "Sessions parallèles", the single authoritative description. For a one-off isolated run in the main tree (no worktree), use `api/scripts/test-isolated.sh [name]` - it exports `TEST_TOKEN` for its process only and runs the full suite against `archilan_test_<name>`.

### What NOT to test

- Doctrine ORM mapping (trust the migration).
- Symfony routing (trust the attribute).
- Pure getters with no logic.

---

## Migration standards

- File naming: `Version{YYYYMMDD}{HHMMSS}.php` - use a timestamp one second after the last migration.
- `up()`: always reversible - pair every `ALTER TABLE ADD` with a `down()` `DROP`.
- `postUp()`: allowed for data backfills. Keep simple - one SELECT batch, update in PHP, no raw JOIN updates.
- Never modify an existing migration once merged to main.

---

## Forbidden patterns (never do these)

```php
// ❌ Raw SQL string - use DBAL QueryBuilder instead
$rows = $conn->fetchAllAssociative('SELECT * FROM session WHERE status = :s', ['s' => 'finished']);

// ❌ DQL - use DBAL QueryBuilder instead
$this->entityManager->createQuery('SELECT u FROM App\Identity\Domain\User u WHERE u.slug = :slug');

// ❌ ORM QueryBuilder (generates DQL) - use DBAL QueryBuilder instead
$this->entityManager->createQueryBuilder()->select('u')->from(User::class, 'u');

// ✅ DBAL QueryBuilder - always this
$qb = $this->connection->createQueryBuilder();
$rows = $qb->select('s.id', 'e.title')
    ->from('session', 's')
    ->join('s', 'event', 'e', $qb->expr()->eq('e.id', 's.event_id'))
    ->where($qb->expr()->eq('s.status', ':status'))
    ->setParameter('status', 'finished')
    ->executeQuery()
    ->fetchAllAssociative();

// ❌ Static mutable state
private static array $cache = [];

// ❌ Domain entity with infrastructure dependency
class User {
    public function __construct(private LoggerInterface $logger) {}
}

// ❌ Controller with SQL
class MyController {
    public function __invoke(Connection $conn): JsonResponse {
        $rows = $conn->fetchAllAssociative('SELECT ...');
    }
}

// ❌ PHPStan bypass via cast
$name = (string) $row['name']; // use is_string() narrowing instead

// ❌ Suppressing PHPStan via @phpstan-ignore without a comment explaining why
/** @phpstan-ignore-next-line */

// ❌ new on infrastructure inside Application
class MyService {
    public function handle(): void {
        $client = new HttpClient(); // inject HttpClientInterface instead
    }
}

// ❌ DB infrastructure injected into Application - use repository/query interfaces
class MyAppService {
    public function __construct(
        private EntityManagerInterface $em,  // ❌ forbidden in Application
        private Connection $conn,            // ❌ forbidden in Application
    ) {}
}

// ✅ Repository interface in Domain, query interface in Application
class MyAppService {
    public function __construct(
        private MyEntityRepositoryInterface $repository,  // entity ops → Domain interface
        private MyDataQueryInterface $query,              // read queries → Application interface
    ) {}
}
```

---

## Membership access control

`ROLE_MEMBER` is a **persistent role** on the `User` entity. It is set when a membership is purchased but is **not automatically removed** when the membership expires. It is therefore **stale-prone** and must never be used to gate access.

### Rules

**AC-M1:** Never use `isGranted('ROLE_MEMBER')`, `#[IsGranted('ROLE_MEMBER')]`, or `in_array('ROLE_MEMBER', $user->getRoles())` to protect an endpoint or feature.

**AC-M2:** Always use `ApiAccessGuard::requireAuthenticatedMember()` in controllers, or `isGranted('IS_MEMBER')` via `MembershipVoter`. Both query the `memberships` table with `expires_at >= now` - they are always up to date.

**AC-M3:** `ROLE_MEMBER` may only be used for **display and filtering** (admin user directory) where slight staleness is acceptable. The Discord member role follows the live membership (story 50.3).

```php
// ❌ Stale - ROLE_MEMBER survives membership expiry in the JWT and the DB row
if (in_array('ROLE_MEMBER', $user->getRoles(), true)) { ... }
$this->denyAccessUnlessGranted('ROLE_MEMBER');

// ✅ Live query - ApiAccessGuard for controllers
$user = $this->apiAccessGuard->requireAuthenticatedMember($request);

// ✅ Live query - Voter for non-controller contexts
$this->denyAccessUnlessGranted('IS_MEMBER');
// or: $this->authorizationChecker->isGranted('IS_MEMBER')
```
