# tests/ — Verification Rules

Scope: how to prove a change works. Applies to every change, not only to test files.

## 1. Scope

- Any PHP change: run lint + format check + `composer analyse` + the `unit` suite before reporting done.
- Change touches DB/ORM/entities: also run the `integration` suite.
- Change touches an admin screen class or its routes/permissions: also run the `admin-screen` suite.
- Change touches Blade/SCSS/JS/rendered output: running the app and looking at it is mandatory (section 5). Reading the template is not verification.
- Change touches `tests/js/*.cjs` sources (`flute-ui.js`, wire store, kit controls): run the Node harness.
- Never report "done" on a claim you did not execute in this session.

## 2. Commands

Run from the repo root.

| Intent | Command |
| --- | --- |
| Full CI-equivalent gate | `composer test` (= `test:qa` + unit + integration + screens) |
| Lint | `composer lint` (`vendor/bin/mago lint`) |
| Format check (CI gate) | `composer format-check` |
| Auto-fix lint + format | `composer fix` |
| Static analysis | `composer analyse` (PHPStan: `phpstan.neon.dist` level 7 on app/bootstrap/config, `phpstan-tests.neon.dist` level 2 on tests) |
| Analyse one file / dir | `vendor/bin/phpstan analyse app/Core/Path/File.php` |
| Analyse a module (not in the gate) | `vendor/bin/phpstan analyse -c phpstan-modules.neon.dist app/Modules/<Name>` |
| Unit suite | `composer test:unit` (= `php tests/parallel.php unit`: every test file in its own process — a warm fork with PHPUnit already loaded — 12 at a time, ~5 s; one process: `composer test:unit:serial`, ~35 s). `TEST_UNIT_WORKERS=4` reduces concurrency for `composer test` on a busy host. `TEST_SLOWEST=10` lists the slowest files, `TEST_NO_FORK=1` uses plain processes |
| Integration suite | `composer test:integration` (one process, one database) |
| Integration suite, parallel | `TEST_DB_WORKERS=12 sh tests/setup-test-db.sh` once (and after every schema change), then `composer test:integration:parallel` (~28 s against ~200 s; each worker uses `flute_test_<n>`; `tests/parallel.php` refuses to start when one of them is missing). To use the copies in the full gate, run `TEST_INTEGRATION_WORKERS=12 composer test` |
| Bring every copy to the whole tree's schema | `sh tests/prepare-module-dbs.sh [flute_test_<n> …]` — core migrations and every `app/Modules/*/database/migrations`, installed in that copy or not; module rows untouched; refuses any database not named `flute_test*` and checks `SELECT DATABASE()` before migrating. Run after `setup-test-db.sh` and after any new migration |
| Build an EMPTY database the way a fresh install does (what CI runs) | `DB_DATABASE=<empty db> php tests/install-schema.php` — the wizard's `schema` stage, then its `tables` stage in a second process; refuses a database that has tables. `php flute migrate` cannot build an empty database. It writes the entity baseline into `storage/app/baseline-migrations`: run it locally only in a throwaway copy of the tree (`git ls-files -co --exclude-standard` + `vendor`), never in the repo |
| Admin screen suite | `composer test:screens` |
| One file | `vendor/bin/phpunit tests/Unit/Core/Admin/AdminSearchResultTest.php` |
| One test method | `vendor/bin/phpunit --filter test_name tests/Unit/...Test.php` |
| Reproduce CI ordering | `vendor/bin/phpunit --testsuite unit --order-by=random --fail-on-skipped --exclude-group requires-modules` |
| S3 against a real bucket | `#[Group('requires-minio')]`, excluded by default; run with `MINIO_TEST_ENDPOINT`, `MINIO_TEST_KEY`, `MINIO_TEST_SECRET`, `MINIO_TEST_BUCKET` and `--group requires-minio` (`tests/Integration/Core/S3StorageMinioTest.php`) |
| Tests of git-ignored `app/Modules` code | tag the class `#[Group('requires-modules')]` and skip when the module class is missing; CI excludes the group |
| JS runtime tests (all) | `node --test --test-timeout=90000 'tests/js/*.test.cjs'` — one file: `node tests/js/<name>.test.cjs`; browser suites need Playwright (§3; CI runs `npm ci` and `playwright install chromium` inside `tests/e2e-sections` — not `npm ci --prefix`, which misreads the lockfile) |
| Strict JS types (CI gate, `tsconfig.strict.json` and `tsconfig.sw.json`) | `composer test:types` (= `npx -y -p typescript@7.0.2 tsc -p tsconfig.strict.json`, then the same with `-p tsconfig.sw.json` for the service worker) — exits 0. Covers the Studio editor / canvas / site scripts and the kit files `sheet`, `overlay*`, `controls*`, `color*`, `comments`, `editor`, and the standard theme's `ui/bottom-sheet.js`. A new or substantially changed script goes into `include` strict-clean. Known debt, NOT gated (strict errors 2026-10-10): kit `toast` 107, `menu` 84, `choice` 73, `tabs` 41, `notice` 39, `state` 35, `lightbox` 7; `tsc -p jsconfig.json` over the repo has no baseline |
| Stale-bytecode-proof run | `php -d opcache.enable_cli=0 vendor/bin/phpunit --testsuite unit` |
| Build/refresh integration DB | `sh tests/setup-test-db.sh` (clones `flute` → `flute_test` inside the `flute-db` container) |
| Bring the stack up | `docker compose up -d` (services: `db`, `php`, `cron`, `queue`; `redis` under profile `cache`) |
| Run a command in the container | `docker compose exec php php flute <cmd>` |
| Local dev server | `php flute serve` → `http://127.0.0.1:8088` |

`mago` (lint + format only) config: `mago.toml` (PSR-12, 120 cols, single quotes, PHP 8.2 target).

**PHPStan policy.** It reads real vendor code through the autoloader — no hand-written stubs. Legacy findings live in `phpstan-baseline.neon` / `phpstan-tests-baseline.neon`; new code never adds entries. Fix the finding; for a genuine false positive fix the type at its source (helper return type, `@mixin`, `@method`) instead of ignoring it. Regenerate a baseline only to *remove* entries you fixed (`vendor/bin/phpstan analyse --generate-baseline=phpstan-baseline.neon`) and check the diff only shrinks. `reportUnmatchedIgnoredErrors` fails the run when a baselined error disappears, so fixing legacy code forces the cleanup. Ignored globally as annotation debt, not logic: `missingType.iterableValue`, `missingType.generics`, `return.unusedType`.

Project rules run inside PHPStan (`tests/PHPStan/Rules`, each with a `RuleTestCase` in `tests/Unit/PHPStan`): `flute.coreReferencesModule` (no `Flute\Modules\*` name or class-string under `app/Core`), `flute.routeFile` (file-level router calls only in `routes.php`), `flute.configEnv` (root `config/*.php` reads env only in `cache.php` / `database.php`), `flute.entityActiveRecord` (every `#[Entity]` extends `ActiveRecord`). Add a rule only when it has zero false positives on the tree.

CI (`.github/workflows/`): `ci.yml` is the gate: level 0 goes first, levels 1–4 then run side by side — 0 lint (actionlint, shellcheck, hadolint, gitleaks, `composer validate`, mago, the DocsCheck and Architecture tests), 1 static (`composer analyse` on 8.2, `composer test:types`), 2 unit + admin-screen on PHP 8.2 **and** 8.3 plus the JS harness (files side by side; failures are read from the original JUnit result), 3 integration against MySQL 8.4 **and** MariaDB 11.8 with Redis 7 (`integration.yml`; schema built in `flute_test` by `tests/install-schema.php`, which ends with an owner and a member account, then copied for 4 workers of `tests/parallel.php`: more than the runner's two cores gain nothing), 4 system (`system.yml`: image build, grype scan, `install.sh`; the worker stage builds in a job of its own), 5 supply chain (`composer audit --no-dev`, pinned actions). The job `CI gate` sums them up; levels 1–4 are skipped when the pushed files cannot affect them (`.github/scripts/changed-scopes.sh`). `weekly.yml` — merged coverage of all suites (unit: one report per file through `TEST_COVERAGE_DIR`, merged by `.github/scripts/merge-coverage.php`), MySQL 8.0 and MariaDB 10.11, the unit suite on PHP 8.4 and 8.5, the system level. `promote-to-main.yml` — the release: it calls `ci.yml`, pushes `main`, `early` and the tag in one push, then calls `release.yml` (archives, checksums, SBOM, GitHub release, Docker image).

## 3. Test layout

- Namespace root: `Flute\Tests\` → `tests/` (autoload-dev). File name must end in `Test.php`.
- New pure-logic test → `tests/Unit/…`, extends `Flute\Tests\Support\FluteTestCase`. Placement: core subsystem (`app/Core/{Router,Database,UI,Api,…}`) → `tests/Unit/Core/<Subsystem>`; admin runtime and admin packages → `tests/Unit/Core/Admin` (flat); core feature module (`app/Core/Modules/{Auth,Payments,Profile,…}`) → `tests/Unit/CoreModules/<Name>`; Sections / Studio → `tests/Unit/{Sections,Studio}`; repo-side tests of third-party modules → `tests/Unit/Modules`. Do not create a second home for an area that already has one.
- New DB/container test → `tests/Integration/{Core,App,Sections}/…`, extends `Flute\Tests\Support\IntegrationTestCase`; it MUST keep `#[RunTestsInSeparateProcesses]` + `#[PreserveGlobalState(false)]` because `bootApp()` loads the whole application into the process.
- Admin screen contracts → `tests/Admin/Screens` (inventory helper: `tests/Support/PageInventory.php`).
- Module tests live in the module: `app/Modules/*/Tests/{Unit,Integration,Admin}` — picked up by the same three suites; gateway drivers' `app/Modules/*/Gateways/*/Tests` run in `integration`.
- A payment gateway module's test extends `tests/Support/Payments/GatewayContractTestCase` (four small methods; the shared cases — forged signature, repeat, short amount, the started payment, currency row, answer format, GET, widget, secrets in the journal, the checkout and a key check — come with it). A shared case must be able to fail for some driver; a check no driver can turn red (an invoice of another gateway, money in another currency) is a core test, written once. `GatewaySandbox` beside it runs any driver on the real payment path without the network.
- JS: `tests/js/*.test.cjs`, plain Node 26, no build step. Browser suites load Playwright through `tests/js/playwright.cjs` (`$PLAYWRIGHT_MODULE` → `tests/e2e-sections/node_modules` → plain `playwright`); in a worktree without that install, point `PLAYWRIGHT_MODULE` at any `node_modules/playwright`. A browser suite ends with `.catch((e) => { console.error(e); process.exit(1); })` — `exitCode` alone leaves Chromium running and the file hangs. Theme-script suites read `app/Themes/standard` (the one tracked theme).
- Playwright e2e (all standalone, NOT in CI, need a live stack at `FLUTE_URL`): `tests/e2e` — whole frontend (site, admin, installer; raises its own environment, see its README), `tests/e2e-sections` — UI-kit e2e (default `http://localhost:8080`). `tests/e2e-studio` — the Studio editor, one suite at a time: `FLUTE_PASS=<admin password> DB_HOST=127.0.0.1 DB_PORT=3307 DB_USERNAME=… DB_PASSWORD=… DB_DATABASE=flute node tests/e2e-studio/<suite>.e2e.cjs` (`FLUTE_URL` defaults to `http://localhost:8088`, `FLUTE_USER` to `admin`; `FLUTE_PASS` has no default and a suite throws without it; details in `app/Core/Modules/Studio/AGENTS.md`).
- **Unique helper class names.** A suite runs in one process, so any extra class declared inside a test file shares one global namespace-qualified name. Give helpers a test-specific name (pattern: `TableFakeRow` in `tests/Unit/Core/Admin/UI/TableLayerTest.php`) or PHP fatals on the second declaration.
- Fixtures: keep beside the suite (`tests/Architecture/Fixtures`, `tests/Support/views`, `tests/Support/Sections`); captured game-server answers live in `tests/Fixtures/ServerQuery/<protocol>/` (player names and addresses replaced by same-length neutral bytes). No DB fixtures in unit tests — use temp dirs and real value objects instead of mocks for cheap collaborators.
- `FluteTestCase::projectPath()` for paths; `FluteTestCase::loadConfigWithoutEnv()` when asserting a config file's code default (host env vars otherwise contaminate it).

## 4. What to test

Priority:

1. Permissions / authorization: allow **and** deny matrix, missing session/user/token. Negative paths get the same depth as happy paths.
2. Money paths: payments, currencies, balances, refunds — state transitions and rollback, gateways mocked.
3. Pure logic: validation rules, routing/middleware resolution, input parsing, CSV/table export escaping, sanitizers, path resolution.
4. Migration-affecting changes: entity/schema edits need the integration suite plus a hand-written migration (`php flute generate:migration`) — boot does not create new tables for you.
5. Bad input: empty values, wrong type, broken JSON, missing file, unknown route, forbidden access.

Do not unit-test: getters that only return a field, `class_exists` assertions, Blade markup string-matching, third-party libraries, anything whose failure a render check would catch faster. Mock only what is external (Steam, gateways, mail, Discord, git/composer network).

## 4a. A test earns its place by failing

Sources: Google *Software Engineering at Google* ch. 12–13, Fowler «Mocks Aren't Stubs», Infection (MSI). A test that cannot fail when the code breaks is deleted or rewritten, not kept for the count.

- **Behaviour, not source.** Call the code and assert what it returns, stores or refuses. Never `file_get_contents()` a class and grep it for a method call — on money and auth that is a test that passes on a broken path. Source scans are for architecture rules only (`tests/Architecture`, `DocsCheck`).
- **Doubles, in order:** real object → fake (a working in-memory implementation, kept true by the same tests the real one passes) → stub (a canned answer the assertion depends on) → mock with call expectations, only when the call itself is the outcome (a mail sent, a gateway hit). Never mock what the project owns just to reach a line.
- **Kill the mutant.** For a guard, a boundary or a permission check, flip it by hand (`>=`→`>`, `!`, an early `return`) and watch the test go red; boundaries are tested at the value and one past it (60 s and 61 s). Infection is not in CI: it starts by running the unit suite in one process, which does not pass. Locally: `infection --filter=<file> --show-mutations` with pcov or Xdebug loaded from an ini file, not `-d` (separate-process tests spawn PHP without it and die on a null coverage).
- **No assertion that holds anyway.** `self::fail()` inside `catch (\Throwable)` is caught by that very catch; `assertInstanceOf(Throwable::class, $e)` after `catch (Throwable $e)` proves nothing; a test that recomputes the expected value with the code under test is a tautology. Use `expectException()` with the exact class, or assert the state after.
- **Deny equals allow.** Every guard gets the refused case on the real entry (page, action, route), not on a copy of the check in the test.
- **Isolated and order-free.** A test makes the rows it reads and removes or rolls back what it writes; it never counts rows it did not make. It never writes into the real `app/`, `config/` or `public/` — temp dirs, `config-test`, its own registry. Time comes from a clock you can set, not `sleep()`; password hashing in tests uses the lowest cost.
- **No assertion on a value in `config/*.php`.** The running site saves settings into those files (a module install points a link, the owner switches a feature), so the file differs from site to site; assert what the code does with a value the test sets.
- **A skip or a missing database is a failure**, never a quiet pass.

## 5. Verifying UI work

A rendered artifact is verified by running it and looking at the result — never by reading the template.

1. Bring the app up: `docker compose up -d`, or `php flute serve` (`http://127.0.0.1:8088`).
2. Log in through the real login modal in a browser (Playwright/Chrome DevTools MCP). A bare `fetch` does not establish a session; `/admin` returns 404 for guests.
3. Navigate to the exact screen you changed, take a screenshot, and inspect the DOM/console. Screenshots and DOM queries beat "it looks right in the diff".
4. Check both themes (light/dark) and a narrow viewport when layout changed.
5. Review against the kit rules in `app/Core/UI/AGENTS.md`.
6. Optional broader sweep: `cd tests/e2e-sections && npx playwright test` against a live stack.

## 6. Gotchas

- **Stale bytecode in CLI.** `opcache.enable_cli` is `On` in this environment (confirmed). A CLI verification run can execute the code as it was before your edit. Prefix with `php -d opcache.enable_cli=0` when a result contradicts the source you just changed.
- **Tests compile into their own directories.** `phpunit.xml.dist` sets `VIEWS_DIRECTORY` and `TRANSLATIONS_DIRECTORY` under `storage/app/cache-test` (resolved only by `Template::compiledDirectory()` and `TranslationCache::catalogueDirectory()` — every reader and cleaner, `template:clear`, `cache:clear`, module flushes, goes through them; unset = `storage/app/views`, `storage/app/translations`). A catalogue keeps the set of files loaded when it was dumped: written into the site's own directory by a test, it broke the dev site afterwards (module strings in the fallback language). Compiled views are named after the component table too (`Template\TemplateCompiler`), so a test's table no longer leaks into the site's, but they stay apart anyway.
- **Tests have their own file cache.** `phpunit.xml.dist` forces `CACHE_DIRECTORY=storage/app/cache-test` (read by `config/cache.php`), so a suite neither reads the dev server's cached Studio layers nor fills its cache from `flute_test`. `php flute cache:clear` does not empty that directory: `rm -rf storage/app/cache-test*` after re-cloning `flute_test` or when a test reads something stale. Compiled views and translations under `storage/app` are still shared.
- **Tests have their own Studio assets directory.** `phpunit.xml.dist` forces `STUDIO_ASSETS_DIRECTORY=storage/app/cache-test/studio-assets` (read by `Studio\Skin\SkinCompiler::root()`): skin sheets and the site script are written and swept there, never in the dev site's `public/assets/theme/` (pinned by `tests/Integration/Studio/SiteScriptFileTest`). A new Studio file that lands in `public/` must go through `SkinCompiler::root()` too. Uploads (`public/assets/uploads`) are still shared — a test that stores media deletes it.
- **App icons and asset pipeline output stay out of `public/` too.** `APP_ICONS_DIRECTORY=storage/app/cache-test/app-icons` (read by `Seo\AppIcons::root()`, pinned by `tests/Integration/Core/ManifestTest`). A unit test of `TemplateAssets` passes a temp public root (`new TemplateAssets($tmp . '/public/')`), puts its sources under `<tmp>/public/assets/` and loads the shared shims from `tests/Support/template_assets_stub.php` — never its own copy.
- **Assets don't update?** Run `php flute cache:clear` — not `php flute template:clear`, which only drops compiled Blade.
- **Seeded permissions missing.** New `CorePermissions` entries only appear in the role editor once persisted; `AuthorizationServiceProvider::persistCatalogOnDrift()` does it on boot, so boot the app (not just a unit test) and re-login before judging a permissions change.
- **Installed git-ignored modules boot inside integration tests.** `bootApp()` loads every module under `app/Modules`, and a module may write at boot (a demo once claimed `reports:3`, `appeals:2` in `inbox_claims` every 10 minutes). CI has no such modules: give fake sources their own keys, or clear the rows right after boot as `ModerationInboxTest::boot()` does.
- **Integration DB is a clone.** `phpunit.xml.dist` forces `DB_DATABASE=flute_test`; re-run `sh tests/setup-test-db.sh` after any schema change or the suite tests an old schema. A database copy must know every module: an active module whose tables a copy lacks breaks every boot there, so follow with `sh tests/prepare-module-dbs.sh`. Never `php flute migrate` from the root without `DB_DATABASE=flute_test…` — it migrates the dev database.
- **Strict PHPUnit config.** `failOnRisky`, `failOnWarning`, `beStrictAboutOutputDuringTests` are on — stray `echo`/`var_dump` in code under test fails the run.
- **CI runs unit tests one file per process** (`tests/parallel.php`), random order inside a file; reproduce a failure with `vendor/bin/phpunit <file> --random-order-seed=<seed>`.
- **A unit test file must pass alone.** `php tests/parallel.php` runs each file in a fresh process, so a helper stub or constant another file happens to define is not there. Need `__()` or `logs()` → `require_once` `tests/Support/translator_stub.php` / `logs_stub.php` in `setUpBeforeClass()`; `BASE_PATH` is defined by `tests/Bootstrap.php`. A namespaced stub declared at file level must be guarded with `function_exists` — the plain runner loads every file into one process.
- **What bounds the suites now.** Unit: two files that wait on real time (`ProviderStallTest`, `ExternalApiTest`, ~5 s each) — a new test that sleeps sets the floor for everyone. Integration: every test is its own PHP process that boots the app (~0.1 s warm, most of it class loading), so the total is work, not waiting; an opcode file cache was tried and breaks compiled-view tests. The runner reports assertion failures and errors from the original JUnit result. It reruns a file only when PHPUnit exits unsuccessfully without either diagnostic.
- **No `**` in `<source>` of `phpunit.xml.dist`.** PHPUnit walks the tree for it at the start of every file that has a separate-process test (0.3 s × 147 files). `tests/parallel.php` builds the `<source>` map once and hands it to every file's process (`tests/Support/SharedSourceMap.php`); without it any deprecation, even an @-suppressed one in vendor, makes the process walk and `realpath()` all of `app/`.
- **A test that scans the tree uses `ProjectFiles::under()`** (`tests/Support/ProjectFiles.php`), never its own `RecursiveDirectoryIterator`: it does not enter dot folders, `node_modules` or `vendor` — a module's `.git` holds more files than the whole engine.
- **A test that writes into a tree every boot scans** (a fixture module under `app/Modules`, a lang file under `app/Core`, compiled route files in `storage/app/cache`) carries `#[Group('solo')]`: `tests/parallel.php` runs those files alone after the rest, otherwise a neighbour boots mid-write and fails on a half-made module.
- **Parallel workers get their own directories.** `TEST_TOKEN` (set by `tests/parallel.php`) suffixes `CACHE_DIRECTORY`, `STUDIO_ASSETS_DIRECTORY`, `APP_ICONS_DIRECTORY`, `VIEWS_DIRECTORY` and `TRANSLATIONS_DIRECTORY` with `-w<n>`; with `TEST_DB_PER_WORKER=1` the database becomes `flute_test_<n>`.
- **Sentinel auxiliary databases use the test DB host and port.** If the regular test account cannot create and grant access to the auxiliary schemas, set `TEST_DB_ADMIN_USERNAME` and `TEST_DB_ADMIN_PASSWORD` for that same test server.
- **A test changes a setting the way the product does** — `config()->set('example.slug', 'x'); config()->save();` or the settings action itself — and reads it back in the same or a spawned process. The save lands in `storage/app/config-test[-w<TEST_TOKEN>]` (`tests/Bootstrap.php` empties it at the start of every process), never in the repository's `config/`: do not write `config/*.php` from a test and do not restore one afterwards. For a value that must not outlive the test at all, `config()->set()` without `save()` is enough.
- **Tests compile their own ORM schema.** `tests/bootstrap.php` sets `ORM_SCHEMA_DIRECTORY=storage/app/orm-test[-w<TEST_TOKEN>]` (processes a test spawns inherit it), so `orm_schema.php` and its state, meta, fingerprint and lock live there and are built from the test database's own active modules; a test never rewrites the dev site's `storage/app/orm_schema.php` and needs no `forceRefreshSchema()` to see a module's entities. After an entity change in a long-lived worker directory: `rm -rf storage/app/orm-test*`.
- **On the host the suites need the dev database address** (`DB_HOST=127.0.0.1 DB_PORT=3307 DB_USERNAME=… DB_PASSWORD=…`); without it an integration test reports MySQL unreachable.
- **A browser suite says `Executable doesn't exist … chromium_headless_shell-<n>`**: the Playwright in `tests/e2e-sections` wants a browser revision that is not downloaded. `npx playwright install chromium` there, or point `PLAYWRIGHT_MODULE` at a three-line module that re-exports that Playwright with `chromium.launch` given the `executablePath` of the revision you have.
- **A core test must not lean on what happens to be in `app/Modules`**: installed modules add privacy contributors, health probes, section addresses, catalog blocks and sitemap providers, and their tables may lag in a database copy. Assert your own keys, give the test a registry of its own (`$app->bind(SurfaceRegistry::class, new SurfaceRegistry())`), or skip classes under `Flute\Modules\`.
- **`--fail-on-skipped` in CI**: a skip means broken infrastructure, not a pass. CI has no `app/Modules`: a test that only checks something against installed modules is tagged `#[Group('requires-modules')]` on that method and skips when there are none; every CI phpunit run excludes the group.
- **CI integration starts from an empty database**, not a dev clone: a test that reads rows it did not create (a currency, a role) passes locally and fails there. `app.key` is read from config only (`config/app.php` ships it empty; locally the git-ignored `config-dev/app.php` holds it), so CI writes `config-dev/app.php` from `APP_KEY` before building the schema, and `config-dev/installer.php` with `finished => true` next to it: the tracked `config/installer.php` is a fresh site.
- **`composer validate`** (non-strict) gates the manifest; `cycle/database` is intentionally pinned to an exact version.

## 6a. Several agents at once

Every agent works in the same working tree, and that tree holds everyone's uncommitted work. These rules hold for an orchestrator and every agent it starts:

- **One list per agent.** Each agent owns one module or one disjoint list of files and edits only that list. A module agent edits no core file: a missing seam goes to the orchestrator in the report.
- **Shared files belong to the orchestrator:** `tsconfig.strict.json`, `types/flute-globals.d.ts`, the core's i18n catalogues. Agents name the lines they need in the report, and the orchestrator applies them.
- **Git is read-only for agents:** `git status`, `git diff` and `git log` only. `checkout`, `restore`, `reset`, `stash`, `clean`, `add`, `commit`, `rm`, `mv`, `apply` and `worktree` act on the whole tree and destroy other agents' uncommitted files.
- **Own database, own stand.** Each agent gets a copy `flute_test_<n>` (`tests/setup-test-db.sh`) and its own port. The dev database `flute` is never written by an agent.
- **A stand shares no directory.** Set `CACHE_DIRECTORY`, `ORM_SCHEMA_DIRECTORY`, `CONFIG_WRITE_DIRECTORY`, `VIEWS_DIRECTORY`, `TRANSLATIONS_DIRECTORY` and `WORKER_GENERATION_FILE` per stand: a relative path (`storage/app/cache-<slot>`…) lands under the repo root, an absolute one is used as given (`Support\ProjectPath::resolve()` — a new reader of such a variable goes through it). Start: `<those variables> DB_DATABASE=flute_test_<n> php flute serve --no-jobs --port=<port>`.
- **Stop a server by its port:** `lsof -nP -tiTCP:<port> -sTCP:LISTEN | xargs kill`. Stopping by process name kills other running stands.
- **Every report states** what a user or a module author will see differently, and what the agent did not verify.
- **A wave of fixes counts as done after a second model reviewed it:** fixes that pass every automated gate still carry real defects.
- **A UI change is done** once the agent has looked at its own screenshots at 1440 and 390 (§5).

## 7. Definition of done

- [ ] `composer lint` and `composer format-check` clean for the touched files.
- [ ] `composer analyse` is green; no PHPStan baseline entries added.
- [ ] Relevant suites green, run in this session, output quoted — not assumed.
- [ ] UI changes verified in a running browser with a screenshot or DOM check.
- [ ] New behaviour has a test at the right level; permissions and money paths have a deny-path test.
- [ ] Schema changes ship a migration and a refreshed `flute_test`.
- [ ] Any durable fact learned that contradicts an `AGENTS.md` rule corrected there in the same change.
- [ ] No `git commit` / `git push` without explicit user approval in this conversation.
