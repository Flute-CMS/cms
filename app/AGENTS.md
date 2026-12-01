# PHP under `app/`

## Scope

Applies to every `.php` file under `app/` — `app/Core`, `app/Helpers`, and the git-ignored `app/Modules/*` and `app/Themes/*` (they ship no own AGENTS.md and inherit this one). Repo layout and commands: root `AGENTS.md`.

## Architectural invariant (read before anything else)

**Core knows nothing about modules or themes. Core ships seams; modules and themes plug into them.**

- Dependency direction is one-way: modules → core, themes → core. Never core → module, never module → module except through a `module.json` dependency plus a public contract.
- No `Flute\Modules\*` import, class-string, file path or config key anywhere in `app/Core`.
- ❌ `use Flute\Modules\Example\Services\PunishmentService;` in core · ✅ core dispatches an event / exposes a registry, the punishments module subscribes.
- Never branch on a module or theme name in core. ❌ `if ($module === 'Example')`, `if ($theme === 'standard')` · ✅ capability check, registry lookup, `ThemeManager::getCurrentTheme()`.
- A feature only one module needs never enters core. Add the extension point; the module registers into it.
- Adding a core `if` for one module is the smell that a seam is missing — add the seam.

Sanctioned seams that already exist (extend these, do not invent parallel ones):

| Seam | Real entry point |
|---|---|
| DI bindings + boot order | `Flute\Core\Support\ModuleServiceProvider` (`register()`, `boot()`; no `contexts()` — a module provider boots in every context), listed in `module.json.providers` |
| Events + listeners | `app/Core/Events/*` (`BeforeRenderEvent`, `AfterRenderEvent`, `OnRouteFoundEvent`, `ResponseEvent`, `UserChangedEvent`, `SignInsRevokedEvent` — end a module's own credential for the user there) via `FluteEventDispatcher`, wired by `Flute\Core\EventListenerRegistrar` |
| Contracts | `Contracts\SitemapProvider`, `FluteComponentInterface`, `ParserInterface`, `TuneInterface`, `RequestBootableInterface` |
| Permissions | `module.json.permissions[]` → `Flute\Core\Authorization\PermissionRegistry`, `PolicyRegistry` |
| Routing / API | `#[Route]` in the module + `Api\ApiRegistry`, `Api\Scope\ScopeRegistry` |
| Page content slots | `Modules\Sections\Sections\ModuleBlocks::lazy($key, $class)`, `ModuleZones::register($owner, $labelKey)` — static entry points over `SectionRegistry` / `ZoneRegistry` |
| Legacy page widgets | `Modules\Sections\Services\LegacyBlockConverters::register($widget, $convert)` — the legacy page converter asks it before falling back to `legacy-widget`; blocks with conditions or permissions are never converted |
| Admin UI | `Admin\UI\Settings\SettingsRegistry`, `Admin\UI\Action\ActionRegistry`, `Admin\UI\Surface\AdminSurfaceRegistry`, `Admin\UI\Home\HomeProviderRegistry`, `Admin\UI\Home\Setup\SetupChecklist`, `Admin\UI\Onboarding\AnnouncementRegistry` |
| Other registries | `Surfaces\SurfaceRegistry`, `Wire\WireRegistry`, `Sitemap\SitemapProviderRegistry`, `Metrics\MetricRegistry`, `GlobalSearch\Services\SearchRegistry`, `Ai\Tools\ToolRegistry`, `Ai\Capabilities\CapabilityRegistry` (register by class name from `boot()`), `Admin\Packages\Server\Services\PanelProviderRegistry`, `Studio\{Decor\DecorRegistry,Fonts\FontRegistry,Presets\PresetRegistry}` |
| Theme resolution | `Flute\Core\Theme\ThemeManager` (`getCurrentTheme()`, `setTheme()`, `loadThemeJson()`) — never a hardcoded theme name or `app/Themes/<name>` path |
| Module lifecycle | `Flute\Core\ModulesManager\{ModuleManager,ModuleFinder,ModuleDependencies}` |

Pre-commit check — must return nothing but docblock prose (3 such lines today, 0 imports, 0 class-strings):

```
grep -rn "Flute\\\\Modules\\\\" app/Core
```

## Language level

Baseline `php: ^8.2` (composer `platform.php = 8.2.999`, `mago.toml php-version = "8.2"`). No 8.3+ syntax.

| Use | Instead of |
|---|---|
| `declare(strict_types = 1);` (Mago spacing) after `<?php` — every `app/Core` file except Entities/views/lang and released migrations, enforced by `tests/Architecture/CoreHygieneTest.php` | omitting it; weak-mode coercion (float→int, null→`strlen`) is a TypeError there, cast explicitly |
| backed enum: `enum Health: string { case Ok = 'ok'; }` | `const OK = 'ok'` string bags |
| constructor promotion: `__construct(private Foo $foo)` | assigning `$this->foo = $foo` in the body |
| `readonly` on promoted deps and value objects | mutable properties with only a getter |
| `match ($x) { A, B => …, default => … }` | `switch` (legacy ones remain in Core, do not add) |
| named args at call sites with booleans/attributes: `#[Route(uri: '/health', methods: ['GET'], name: 'health')]` | positional `true, false, null` tails |
| first-class callable `$this->render(...)` | `[$this, 'render']`, `'strlen'` |
| `?->` on nullable chains | `$x !== null ? $x->y() : null` |
| `: void` on commands, `: never` on always-throw/exit | untyped returns |
| typed properties and full param/return types everywhere | `@var`-only docblocks |
| `final class` by default for NEW classes | open classes "just in case". Do not bulk-finalize existing public classes: third-party modules may extend them |

- Entities are the documented exception: `app/Core/Database/Entities/*` have **no** `declare(strict_types = 1)` and are non-final `class X extends ActiveRecord` with public typed `#[Column]` props. Keep that shape.
- Released migrations (`app/Core/Database/Migrations/*`) stay byte for byte as shipped: Mago and the app PHPStan run skip them, the tests config scans them.
- `never` is currently unused in Core — introduce it only where the function provably cannot return.

## Style

- PSR-12 via Mago (`preset = "psr-12"`, print-width 120, tab-width 4, spaces, LF). Never hand-format; run `composer fix`.
- Mago also enforces: `sort-uses`, `separate-use-types`, `expand-use-groups`, `trailing-comma`, `empty-line-before-return`, `empty-line-after-method`, single quotes.
- Hard lint errors: `no-debug-symbols` (no `dd`/`var_dump`/`dump` left in), `no-eval`, `constant-condition`, `no-noop`, `no-self-assignment`, `loop-does-not-iterate`, `no-empty-loop`.
- Warnings that fail CI (`minimum-fail-level = "warning"`): `single-class-per-file`, `no-empty-catch-clause`, `no-redundant-use`, `str-contains`, `str-starts-with`, `combine-consecutive-issets`.
- Short arrays `[]` only. One class/interface/trait/enum per file, filename = symbol name, no `.class.php`.
- Naming: classes/enums `StudlyCase`; new interfaces suffix `Interface` (existing role-named contracts like `WireSurface`, `StorageDisk`, `SitemapProvider` stay — do not rename, do not copy); traits live in `Concerns/` named for their role (`HandlesX`, `ManagesX`) — the `Trait` suffix is only for standalone reusable traits (`ContainerTrait`); methods `camelCase`; booleans read as predicates (`isDev()`, `hasPublishedHome()`, `$healthy`).
- Size caps: controller/service/helper ≤400 lines, view ≤300. Over 500 → split by responsibility (extract a `Concerns/` trait or a `Handlers/` class, as `Packages/*/Controllers/Concerns` already does). Do not split just to game the number.

## KISS / DRY / SOLID, applied

- Climb the ladder before adding code: does it need to exist → does it already exist here → does PHP/Symfony/Cycle already do it → does an installed dependency do it → can it be one line.
- Rule of three. Two similar blocks stay duplicated; extract on the third, or earlier only when both copies must change for the *same* reason.
- Different reasons to change → keep separate even when the code looks identical today (e.g. an admin validator and a public API validator).
- SRP boundaries in this codebase: `Controllers/` = HTTP in/out only; `Pages/` + `Platform/Screen` = layout/field declaration; `Services/` = domain logic, reusable and testable; `Handlers/` = one action triggered from a screen; `Entities/` = persistence shape, no business rules.
- DI over service location: type-hint dependencies in the constructor. `app('x')` (~700 uses) is legacy and acceptable only in helpers, providers, Blade-facing code and static context; never introduce it into a new service that could take the dep in `__construct`.
- Add an interface only with a second implementation or a real test seam. `app/Core/Contracts` has 6 interfaces for ~2800 files — that ratio is correct.
- Over-engineering, concretely:
  - ❌ `interface HealthCheckerInterface` + `DefaultHealthChecker` for `HealthController::databaseOk()` · ✅ the private method it already is.
  - ❌ `AppEnvironmentResolverFactory` wrapping `AppEnvironment::fromName()` · ✅ the static on the enum.
  - ❌ a `PermissionPolicy` class per domain · ✅ `can_read('admin.users')` / `Perm::view()` as `app/Helpers/Access.php` does.

## Structure

- PSR-4: `Flute\` → `app/`; `Flute\Admin\` → `app/Core/Modules/Admin/`; `Flute\Modules\<Name>\` → `app/Modules/<Name>/`. Namespace must mirror the path exactly.
- Placement: HTTP → `Controllers/`; domain logic → `Services/`; single actions → `Handlers/`; admin UI → `Packages/<Feature>/{Controllers,Pages,Handlers,Services,Resources}`; persistence → `Core/Database/Entities/`; enums → `Enums/` or a feature-local `Values/`.
- Routing: `#[Route(uri:, methods:, name:, middleware:)]` on the action only (90 files). No route files, no route arrays. Programmatic registration only when the attribute cannot express it (a route that exists only under a config flag). Middleware *exclusion* is `withoutMiddleware:` on the attribute, see `HealthController::app()`.
- Migrations only via `php flute generate:migration`; a new entity table is never auto-created.
- Global helpers: `app/Helpers/*.php` are auto-loaded by `bootstrap/app.php` (glob). `Env.php` is required before `vendor/autoload.php` (in `bootstrap/app.php`, `bootstrap/dev-reload-gate.php`, `tests/Bootstrap.php`), so `env()` is ours, not the illuminate/support one that needs phpdotenv. Add one only when it is a site-wide, one-line facade over an existing service, and always guard with `if (!function_exists('name'))`. Anything with branching or state belongs in a service.
- No facades, no static mutable state, no singletons hand-rolled outside the container.

## Modules and themes

Corollaries of the invariant above, from the module/theme side:

- Talk to another module through its public `Services`/`Contracts` only. Never `use` its `Controllers`, `Handlers`, `Entities`, `Support` internals.
- Declare every cross-module dependency in `module.json` (`dependencies`, `providers`, `permissions`). Undeclared dep = broken boot order.
- Never assume another module is installed — guard with `ModuleManager` / a container check, degrade quietly.
- Never patch, edit or copy `app/Core` files; never reflect into core internals (`ReflectionClass` on a core class, private property access, container rebinding of a core service).
- Register class names, not objects: every request boots every module. Registries take `X::class`, a `lazy('key', X::class)` or a closure (`integrationsLater()`, `AiGenerators::later()`); a key is a literal where a constant would load its class.
- Register into a seam instead: `ToolRegistry::register(...)`, a listener on an `app/Core/Events` event, a `ServiceProviderInterface` binding.
- `app/Modules/*` and `app/Themes/*` are git-ignored — they ship no own AGENTS.md and inherit this file.
- Themes are presentation only: no business logic, no DB writes, no route registration.
- Sellable functionality ships as a module, not in core.

## Errors and safety

- Throw typed exceptions from `Exceptions/`; do not return error codes/`false` sentinels from domain code.
- No empty `catch` (Mago-enforced). Catch only to add context, translate, or log — then rethrow or return an explicit result.
- Validate at the trust boundary: request objects (`FormRequest`, `FluteRequest`), CLI input, and webhook payloads. Never "simplify away" validation, permission checks, escaping, or a11y attributes.
- Permission checks are non-negotiable: `can_read()` / `can_write()` / `middleware: ['can:...']` on every admin surface.
- Output is escaped by default in Blade; `{!! !!}` requires a sanitized source you can name.
- Secrets never as literals in `config/*.php` — use `config-dev/` locally; never commit `.env` or keys.

## Comments

Default: **no comment** — new code ships without any unless it passes the test below. Two kinds are allowed, nothing else: (1) a one-line description of a public class or method only when its name, namespace and signature together still leave its purpose unclear — rare, never on constants, properties, entity fields, private methods or tests; (2) the non-obvious — why, an invariant, a quirk workaround — that the next edit would otherwise break. Test: if removed, would a competent reader misread or break the code? No → delete. Yes → keep, 1–3 lines. A comment that narrates the steps of the code below it is always wrong: rename or extract instead.

- English only, in all production code (`app/`, themes, modules, `public/`). One language per file — delete RU prose rather than translate it. RU belongs in human docs only.
- Keep: why/trade-off (what breaks if changed) · invariant (must / must-not / only-if) · workaround for a browser/lib/HTML quirk + reason or issue id · PHPDoc `@var`/`@param`/`@return`/`@throws` when the signature cannot express the type · tooling directives (`// @ts-check`, `// @mago-expect …` + one-line reason) · runtime HTML markers consumed by code (`<!-- __PLACEHOLDER__ -->`) · one-line vendor fork header (`FORK of <upstream> <ver> — <patch>`).
- Delete on sight: restating the code (`// Get user`, `/** Get the users */`) · empty or broken PHPDoc (bare `@return void` on an obvious method) · commented-out code · changelog/history notes (`// updated deps`, "was X before") · section banners (`// === helpers ===`, `/* ---- palette ---- */`, unicode box lines) · decorative HTML (`<!-- Admin Section -->`) · chat, jokes, essays · TODO with no owner, action or ticket.
- No product or brand names. Comments describe Flute behavior, never "looks like X". ❌ `/* kit model — Brand warm */`, `// same mapping as BrandX buttons` · ✅ delete, or `// kit variant map; keep in sync with x-button`. Same for demo copy. Allowed: package/import ids, license lines, vendor fork attribution, protocol-mandated error/API strings, a path into `vendor/`.
- Tests: no prose docblocks on test classes or methods — the test name is the description; a comment only for a non-obvious setup reason.
- PHP: no docblock on private trivial methods. Never repeat a type already on the 8.2 signature (`string $id` → no `@param string $id`). Typed tags over prose. Public API gets dense `@param`/`@return`/`@throws`, no essay.
- SCSS/CSS: kit and component SCSS ship **zero** comments. Token maps get real invariants only (`/* field fill = --default, never --surface (invisible on surface hosts) */`), never group banners — group by naming (`--surface-*`, `--overlay-*`). Forked vendor CSS may keep a one-line fork header.
- Blade/HTML: `{{-- … --}}` for a rare author note (not shipped); `<!-- … -->` only for runtime placeholder / fail-soft markers. `<!-- Section -->` is forbidden. PHP inside Blade follows the PHP rules.
- JS (classic/no-build): same why-only bar. ❌ `// ========= INIT =========`, `// Get the button`. Large files → split the file, never fake modules with banner comments.
- The whole tree (core, kit, themes, modules) was swept to this bar on 2026-10-16. Every edit keeps it: strip dead prose in the touched region, never add new. Prefer deleting over rewriting.

## Decomposition

One unit = one job, named so the call site reads without opening it.

- Extract a block into a method when it has its own name (a step a reader would describe in a phrase), is reused, or the method passes ~40 lines / two levels of nesting. Extract a class or file when a group of methods shares state of its own or the file nears the size limit (`AGENTS.md`: service ≤ 400, view ≤ 300).
- Inline the opposite: a private one-line wrapper, a helper called once whose body is clearer than its name, an interface with one implementation, a value object that only carries two scalars through one call, a Blade partial included once with no reason to stand alone.
- No layers for later: no factory for one product, no config for a value that never changes, no event nobody listens to.
- Same shape everywhere: a module copies the structure of the closest existing module (`Services`, `Contracts`, `Values`, `Admin`, `Http`), not its own invention.

## Before you finish

- Run `composer fix` (mago lint --fix + format), then `composer test` (`test:qa` = mago lint + format --dry-run + PHPStan, plus phpunit suites). CI gate is `composer test`.
- Scoped alternative while iterating: `composer lint`, `composer format-check`, `composer analyse`.
- `composer analyse` (PHPStan) covers `app/Core`, `app/Helpers`, `bootstrap`, `config` and `tests` only. For module work run `vendor/bin/phpstan analyse -c phpstan-modules.neon.dist app/Modules/<Name>`.
- Re-read the touched hunks against **Comments** above: no new prose, no banners, no brand names.
- Learned a durable fact that contradicts a rule? Fix the rule in the nearest `AGENTS.md` in the same change. There are no separate handover documents.
- Never run `git commit` / `git push` without explicit approval in the current conversation.
