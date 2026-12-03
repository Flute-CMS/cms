# Flute CMS — agent guide

Engine for gaming communities. PHP 8.2+, Symfony components, Cycle ORM (ActiveRecord), Blade (`illuminate/view`, set up by `Flute\Core\Template\Blade`).

Rules are **nested**: read the nearest `AGENTS.md` to the file you touch. This root file holds only what is global.

| Working on | Read |
|---|---|
| any PHP under `app/` | `app/AGENTS.md` |
| container, providers, events, config, cache | `app/Core/AGENTS.md` |
| routes, middleware, HTTP semantics | `app/Core/Router/AGENTS.md` |
| entities, migrations, queries | `app/Core/Database/AGENTS.md` |
| public API, scopes, keys, response envelope | `app/Core/Api/AGENTS.md` |
| Game Link: commands to a game server, incoming events, play sessions | `app/Core/Api/GameLink/AGENTS.md` |
| site bots: shared commands, the Telegram and Discord bots | `app/Core/Bots/AGENTS.md` |
| `/staff`, moderator queues, reports, write restrictions, staff notes | `app/Core/Moderation/AGENTS.md` |
| comments, reactions | `app/Core/Discussion/AGENTS.md` |
| login, sessions, 2FA, permissions | `app/Core/Modules/Auth/AGENTS.md` |
| invoices, gateways, balance | `app/Core/Modules/Payments/AGENTS.md` |
| first-run install wizard, its stages, hosting-panel guides | `app/Core/Modules/Installer/AGENTS.md` |
| Blade engine, theme resolution, public assets | `app/Core/Template/AGENTS.md` |
| `<x-*>` kit components, any UI markup | `app/Core/UI/AGENTS.md` |
| Studio versions, share links, pre-publish check, game starters, page SEO, site translation | `app/Core/Modules/Studio/AGENTS.md` |
| admin screens, tables, forms, actions | `app/Core/Modules/Admin/AGENTS.md` |
| admin wizard, charts, entity picker, grouped table rows | `app/Core/Modules/Admin/UI/AGENTS.md` |
| Flute AI contract (`app/Core/Ai`); the assistant, MCP and Studio AI themselves | `app/Core/AGENTS.md`; the private module implementing the contract carries its own `AGENTS.md` |
| admin SCSS, tokens, Blade views, client JS | `app/Core/Modules/Admin/Resources/AGENTS.md` |
| tests, verification, CI | `tests/AGENTS.md` |
| `app/Modules/*`, `app/Themes/*` | inherit `app/AGENTS.md` (`app/Modules` and every theme but `standard` are git-ignored) |


## Architectural invariant

**The core knows nothing about what extends it.**

- Dependency direction is one-way: modules → core, themes → core. Never the reverse.
- No `Flute\Modules\*` import, class-string or path under `app/Core`.
- No branching on a module or theme name in core.
- A feature only one module needs never enters core — add the extension point instead and let the module register into it. Seams are catalogued in `app/Core/AGENTS.md`.
- Check before commit: `grep -rn "Flute\\\\Modules\\\\" app/Core` returns nothing but docblock prose. `composer analyse` enforces it (`flute.coreReferencesModule`).
- Not even by name: outside `app/Modules` (code, tests, docs, i18n, config) describe the seam, never a real module; `Example` is the placeholder. Tests of a module live in `app/Modules/<Name>/Tests`. `tests/Unit/DocsCheck/NoModuleNamesInCoreTest.php` fails on module paths and namespaces; module names left in prose and data are residue to remove, not precedent.

## Layout

| What | Where |
|---|---|
| Entrypoint | `public/index.php` → `bootstrap/app.php` |
| Kernel / container | `app/Core/App.php`, providers in `app/Core/ServiceProviders/` |
| Pages shown before the app boots | `bootstrap/service-page.php` is the one shell (inline, reads no files) for the emergency 500, update in progress, vendor install and dependency error; `public/maintenance.html` is its static copy for Apache's 503; root `index.php` + `setup/` is the wrong-document-root helper |
| Core subsystems | `app/Core/{Router,Database,Template,Theme,Cache,Events,Support}` |
| Core feature modules | `app/Core/Modules/*` (Admin, Payments, Icons, Installer, Studio, …) |
| UI kit | `app/Core/UI/Resources/views/components/**` |
| Admin | `app/Core/Modules/Admin` (PSR-4 `Flute\Admin\`) |
| Third-party modules | `app/Modules/Vendor/Feature` (git-ignored) |
| Themes | `app/Themes/name` (`standard` is tracked; any other is git-ignored) |
| Global helpers | `app/Helpers/*.php`, loaded by glob in `bootstrap/app.php` |
| Vendored Cycle fork | `packages/cycle/{orm,database,entity-behavior}` — path repository in `composer.json`, installed as copies. Never edit in place: change the fork's `flute` branch (base tag and commit in each package's `composer.json` → `extra.flute-fork`), copy it here, then `composer update cycle/orm cycle/database cycle/entity-behavior` |
| Vendored wire dependency | `packages/clickfwd/yoyo` — the upstream repository no longer exists, so the 0.10.1 source lives here (only its `illuminate/container` constraint is widened and one implicit nullable parameter is spelled out) and installs through the same path repository (`packages/*/*`) |
| Vendored SCSS compiler | `packages/scssphp/scssphp` — scssphp 2.1.0 with five files changed for speed only (the scanner takes a run of plain characters in one call, a selector keeps its text once built, an unquoted string without a newline is written as is): about a fifth faster, and every sheet compiles to the same bytes as upstream. On a new upstream release take its source, re-apply the diff against the base in `extra.flute-fork`, and compile every sheet with both before `composer update scssphp/scssphp`; deleting the folder and running that update returns to upstream |
| Config | `config/*.php`, dev overlay `config-dev/*.php` — a new key goes in both. `.gitignore` tracks only the engine's own files in `config/` by name (a module's settings file stays local): a new core config file gets its `!/config/<name>.php` line. `config/installer.php` ships a site that is not installed; a working copy keeps its `finished` flag in `config-dev/installer.php` |
| i18n | `i18n/<locale>/<domain>.php` |
| Migrations | `app/Core/Database/Migrations/` (released ones stay as shipped), `storage/migrations/` (the site's own), `app/Modules/<Name>/database/migrations/` |
| Runtime state | `storage/`; compiled artifacts in `storage/app/compiled/` |

PSR-4: `Flute\` → `app/`; `Flute\Admin\` → `app/Core/Modules/Admin/`; `Flute\Modules\Name\` → `app/Modules/Name/`; `Flute\Tests\` → `tests/`. Composer merges `app/Modules/*/composer.json`.

## Commands

| Intent | Command |
|---|---|
| Install deps | `composer install` |
| Lint + format check (CI gate) | `composer test` |
| Auto-fix | `composer fix`; one file: `vendor/bin/mago format <file>` run from the repo root — from a module folder it misses `mago.toml` and rewrites to PHP 8.4 syntax |
| Static analysis (PHPStan + project rules) | `composer analyse` |
| Unit tests | `composer test:unit` |
| Dev server (`127.0.0.1:8088`) | `php flute serve` |
| Clear app + asset caches (SCSS/JS) | `php flute cache:clear` |
| Clear compiled Blade only | `php flute template:clear` |
| Generate a migration | `php flute generate:migration` |
| Apply migrations | `php flute migrate` |
| Rebuild compiled config/providers | `php flute optimize` — `cache:clear` never touches `storage/app/compiled/` (a deploy artifact). It is read whenever `APP_ENV` is not dev, and `php flute serve` sets none, so after editing `config/*.php` run `optimize` (or `optimize:clear`) |
| List routes | `php flute route:list` (details: `route:detail <uri>`) |

No module scaffolder — modules are written file by file.

## Hard rules

- Routes: `#[Route]` attribute only. No route files. Exception: admin `routes.php` (`Router::page`/`Router::screen`) — see `app/Core/Router/AGENTS.md`.
- Entities extend `Cycle\ActiveRecord\ActiveRecord`. Schema changes only via `generate:migration`: nothing is created at boot, and an entity without a migration silently no-ops on insert.
- Module APIs: call public services and contracts only (`Contracts`, `Services`, `Values`, `Events`, `Exceptions`); respect `module.json` dependencies — `modules` (hard) or `suggests` (soft: every use guarded by `module_active('Key') && class_exists(…)` — composer autoloads a module that is on disk but switched off, so `class_exists()` alone passes and the code hits tables that are not there), checked by `tests/Architecture/ModuleIsolationTest`.
- Icons: Solar everywhere — `<x-icon path="sl.linear.*" />` (`sl.bold.*` for a filled glyph). Solar has no bare plus, minus, cross, sword, skull, table, heading or text-align glyphs: those are `tb.outline.*` (a check is `sl.linear.unread`). Brand logos are `si.brands.*` (Simple Icons), never a Phosphor `*-logo`. No other `ph.*` in code: stored values an owner picked keep working, new markup does not add them. `flute.*` for first-party marks (`flute.ai` = Flute AI, `flute.logo` = the Flute mark; sources in `app/Core/Modules/Icons/Resources/flute/`). Never inline SVG.
- File size: controller / service / helper ≤ 400 lines, view ≤ 300; over 500 → split.
- `config/*.php` holds literal values for product settings; env is read only for infrastructure keys (`cache`, `database`).
- No secrets in the repo. `storage/` is writable; only `public/` is web-exposed.
- Branches: `main` stable, `early` default dev.
- Never run `git commit` or `git push` without explicit approval in the current conversation. Push approval is required every time.

## Client JS

- Shared client code stays no-build compatible: classic scripts, `// @ts-check`, globals declared in `types/*.d.ts`: the public contract (what a module may call) in `types/flute-globals.d.ts`, a script family's internals in its own `types/flute-<family>.d.ts`. One global has one declaration: two files declaring it with different shapes fail the gate. Nothing in the request path depends on Node: `tsc` only checks (`noEmit`). A file in the strict gate is clean without `@ts-ignore` / `@ts-nocheck` / `@ts-expect-error`, and a third-party library gets the minimal shape the code uses, not `any`.
- Split large scripts into feature/runtime chunks loaded before a small entrypoint. No new monolithic component files. A split script gets ONE Blade partial as the home of its ordered chunk list (kit: `ui::partials.{overlay,controls,color,kit}-scripts`, wire client `ui::partials.flute-ui-scripts`, store `ui::partials.store-scripts`); every loader includes it. A split never adds a request: the chunks go into the `@bundle` the file was in (a partial takes `['bundle' => true]`; several kit families share one bundle through `ui::partials.kit-scripts`).
- `composer test:types` is the strict-types gate. `tsconfig.strict.json` takes every core script by folder glob (`app/Core/**`, `app/Themes/standard/assets/scripts/**`, `public/assets/js/{*,app/*,lk-payment/*}.js`, all `types/*.d.ts`), so a new core script is checked from its first line; outside it stay only third-party code (`**/vendor/**`, `public/assets/js/{libs,htmx}/`) and the generated `public/assets/js/{cache,bundle}/`. The service worker (`public/sw.js` + `public/assets/js/sw/*.js`) needs the `WebWorker` lib and is checked by `tsconfig.sw.json`. Core files only; a module keeps its own `tsconfig.json` extending it (`npx -y -p typescript@7.0.2 tsc -p app/Modules/<Name>/tsconfig.json`).
- Client translations are plain text: `translate()` may return cached text or the key while the backend cache warms, `asyncTranslate()` returns awaited text, DOM hydration uses `data-translate` / `data-translate-attribute` plus optional JSON `data-translate-replace`. Never inject placeholder `<span>` wrappers from translation helpers.
- A script inside swapped content runs again on every visit: `document`/`window` listeners and observers go behind a once-flag on `window`; whatever belongs to one element (a listener elsewhere, a timer, an observer, a third-party widget) ends with `Flute.lifetime(el)` — an `AbortSignal` aborted while htmx still has the element in the page, or after the swap settles for morph removals (`flute-bridge.js`, `tests/js/flute-lifetime.test.cjs`). No document speculation rules: Chrome keeps every swapped-out page they ever saw.
- Asset paths keep an inner `app/` segment (`assets/scripts/app/x.js` resolves); only a **leading** `app/` is stripped as the PSR-4 root — `AssetResolution::applyAssetReplacement`, pinned by `tests/Unit/Core/Template/AssetResolutionPathTest.php`.

## Working style

- **Grep before Read.** Never read a 300+ line file to find one function.
- **Edit, never rewrite.** Targeted `oldString`/`newString`; show changed lines, not whole files.
- **Parallel calls.** Independent reads and greps go in one turn.
- **Subagents** only for cross-domain work or more than five files. Never for a one-file change. Several agents in parallel follow `tests/AGENTS.md` §6a.
- Verify a rendered artifact by running it, not by reading it — `tests/AGENTS.md`.
- Report honestly: failing test → show the output; skipped step → say so.

## Commits

Imperative, scoped: `core: fix router cache`, `module:Example add refund hook`. PR must state purpose, linked issues and verification steps, with `composer test` green. Never commit generated output under `public/`.

## Keeping these files true

These `AGENTS.md` files are the project's memory — there are no prose handover documents. When you learn a durable fact that contradicts a rule here, fix the rule in the same change.
