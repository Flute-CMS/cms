# AGENTS.md — app/Core/Router

Supersedes the "Routing and middleware" section of `app/Core/AGENTS.md`. Container/events/config live there; do not duplicate.

## Scope

`Router.php` (aliases + groups) · `Concerns/` (registration, deferred tables, groups, lookup, dispatch, middleware resolution) · `AttributeRouteLoader.php` + `ControllerScanner.php` (discovery) + `RouteDefinitionBundle.php` / `DefinedRoutes.php` (cached definition lists and their index) · `Route.php` (runtime route) · `Annotations/` (attributes) · `Middlewares/` · `ActiveRouter/` (vendored `dwightwatson/active` port for nav highlighting).

## Declaring a route

- Attributes only: `Annotations/Route` (+ `Get`/`Post`/`Put`/`Delete` shorthands, all `IS_REPEATABLE`).
- Params: `uri`, `methods = ['GET']`, `name`, `middleware` (string|array), `where` (regex requirements), `defaults`, `inherited`, `withoutMiddleware` (string|array, mirrors `Route::withoutMiddleware()` — e.g. a PSP webhook excluding the global `csrf` unshift).
- Class-level `#[Route]` + method-level merge via `Route::inherit()`: URI concatenated, **name concatenated by raw string** (`$parent.$child`) — put the separator in the child (`name: '.edit'`).
- `#[Middleware([...])]` on class or method; class chain walks parents, then method, then the route's own `middleware:`.
- Only **public, non-static** methods are scanned. Static methods are skipped silently.
- Scanned dirs: module `Http/Controllers/` or `Controllers/` (+ `Submodules/*/Controllers`) via `HandlesModuleRoutes::loadRouterAttributes()`; core providers use `router()->registerAttributeRoutesFromClass(X::class)`.
- ✅ `#[Route('/profile/{id}', methods: 'GET', name: 'profile.show', where: ['id' => '\d+'])]`
- ❌ `#[Route('/profile/{id}')] public static function show()` — static is never registered.

## Core addresses by name

A link to a core page is `route()` by name, never a literal (`url(route(...))` where an absolute URL is needed — mail, bots, API):

| Name | Address |
|---|---|
| `login` | `/login` |
| `profile.show` | `/profile/{id}` (id or the player's own address, `$user->getUrl()`) |
| `auth.social` | `/social/{provider}` (sign in with, or bind, a social network) |
| `wire.action` / `wire.fragment` | `/wire` (POST / GET) |
| `lk` | `/lk` (top-up page) |
| `admin.ui.action` / `admin.ui.surface` | `/admin/ui/action`, `/admin/ui/surface` |
| `admin.players.show` | `/admin/players/{player}` |
| `admin.players.user` | `/admin/players/user/{user}` |
| `admin.servers.index` | `/admin/servers` (the servers list) |
| `admin.servers.deliveries` | `/admin/servers/deliveries` |
| `admin.servers.show` | `/admin/servers/{id}` (the server card) |
| `admin.main-settings` | `/admin/main-settings` (site settings; a module section links by `SettingsPlacement::urlFor()`) |
| `admin.marketplace` | `/admin/marketplace` (the module catalogue) |

- Extra parameters become the query string: `route('admin.ui.action', ['_surface' => $id, '_action' => 'save'])`.
- `router()->address($name, $uri)` (`Concerns/HandlesRouteLookup`) names an address whose route the current request may not register — admin screens (registered on admin requests only) linked from a public page, `/login` with sign-in switched off. `route()` falls back to it; a registered route of the same name wins. Declared in a provider that boots in every context, next to the real route's owner (`AdminSurfaceServiceProvider`, `AuthServiceProvider`).
- The wire and admin-surface endpoints register in CLI too, so a test that renders a form resolves their names. Pinned by `tests/Integration/Core/Router/NamedCoreAddressesTest.php`.

## Section address as a setting

The first segment of a section (`/example`, `/news`) is the site owner's to choose. Written into the URI as `{@config.key:default}`:

- ✅ `#[Route('/{@example.slug:example}', name: 'example.')]` on the class, `#[Route('cart/{id}', name: 'cart')]` on the method → `/example/cart/5` until `example.slug` is saved as something else. Works the same in `router()->get('/{@example.slug:example}/x', …)`; not in a group `prefix`.
- The placeholder is the **first segment** and the same `key:default` pair in every route of the section. It is replaced in `Router::addRoute()` (`Concerns/HandlesSectionAddresses`), so the cached definitions keep it as written and never go stale; the URI as written stays in the Symfony route option `SectionAddress::OPTION` — that is how the routes of a section are told from everyone else's. `route('example.cart', …)` gives the present address; a config value that is not an address falls back to the default.
- Settings field, one line in the module's `#[AdminSettings]` provider: `SettingDefinition::make('example.slug')->section('example')->address('example')` (control `address`; label and help default to `validator.address.*`). On save `SettingsPersister::refusedAddresses()` answers at the field: `invalid` (`SectionAddress::clean()` — lowercase Latin letters, digits, hyphen, ≤ 32, case folded, slashes trimmed), `reserved` (`SectionAddress::RESERVED` or a file/directory of that name in `public/`), `taken` (first segment of any route that is not this section's, another address field of the same form, a redirect rule from that address). Empty = the default. `persist()` stores nothing a refusal applies to, whoever calls it.
- `SectionAddress::moved($key, $from, $to)` (called by `persist()`): past addresses go to the list `<key>_former` beside the key; menu and footer links (`NavbarItem`, `FooterItem`) and redirect rules that led into the section are rewritten to the new address; a rule that would lead to itself is deleted; the page cache, the sitemap cache and navbar/footer caches are dropped; the live route table follows at once (`Router::followSectionAddresses()`). The new address is removed from every section's `_former` list — a return, or another section taking it, ends that redirect. Outside the router (module install, a disabled module, a queue job): `SectionAddress::path('/{@example.slug:example}/cart')` gives the present path from the same placeholder; a module's menu item is declared in `module.json` and follows the address by itself (`app/Core/AGENTS.md`, `ModuleMenu`).
- Old address → **301** to the same path and query under the present one: `SectionAddress::forward()`, called in `dispatch()` only when the answer is 404 and the method is GET/HEAD. No database, no listener, always one hop (the target is the present address, never a stored one).
- Resident worker: `restoreBootRoutes()` calls `followSectionAddresses()` before every request — routes registered at boot move in the live tables and in the boot copy. A worker thread learns a config saved by *another* thread only when it is recycled (true of every setting, not of this one alone).
- A module that is off registers no routes: its address is free and its past addresses redirect nowhere.
- Never read the slug to build a link by hand (`'/' . config('example.slug')`) and never write the section's path as a literal — in a template, in JS (pass `route()` through a `data-*` attribute) or in a test: `route()` by name. The sitemap reads the live table and follows by itself.

## Middleware

| Alias | Class | Does |
|---|---|---|
| `can` | `CanMiddleware` | requires all listed permissions (`can:admin`) |
| `can.any` | `CanAnyMiddleware` | requires one of N (`can.any:a,b`) |
| `csrf` | `CsrfMiddleware` | token check on unsafe methods; forces validation in prod even if `app.csrf_enabled=false` |
| `auth` | `Auth\...\IsAuthenticatedMiddleware` | session-authenticated only |
| `guest` | `Auth\...\IsGuestMiddleware` | anonymous only; a signed-in user is redirected home (a sign-in or sign-up soft-refreshes the page it happened on) |
| `elevated` | `Auth\Middleware\ElevatedMiddleware` | sudo mode (`ElevationService`) for controller routes; `elevated:moderation,<route parameter>` asks for the moderation class, the parameter names the account acted on (one's own stays strict) |
| `htmx` | `HtmxMiddleware` | htmx-only endpoint guard |
| `htmx.shell` | `HtmxShellMiddleware` | in `default`: a boosted nav crossing site ↔ `/admin` gets `HX-Redirect` (full load of the other shell) |
| `prefetch.readonly` | `PrefetchReadOnlyMiddleware` | in `default`: a GET with `X-Flute-Prefetch` (a page read ahead on hover, `prefetch.js`) runs in a database transaction that is rolled back — no view counted, nothing marked read; the client repeats the request once the page is really opened |
| `request.id` | `RequestIdMiddleware` | reuse/generate `X-Request-Id`, push into Monolog |
| `throttle` | `RateLimiterMiddleware` | rate limit (runs once per request — dedupe matters); a route's own `throttle:by,limit,seconds` replaces the default-group `throttle`; the shared cache is wired explicitly in `RouterServiceProvider` — PHP-DI autowiring skips optional ctor params, so never rely on a `= null` default for injection |
| `token` | `TokenMiddleware` | static API token check |
| `scope` | `Api\...\ScopeMiddleware` | OAuth scope check |
| `api.auth` | `Api\...\AuthTokenMiddleware` | bearer-token auth |
| `link` | `Api\...\LinkServerMiddleware` | request from a game-server plugin: GameLink token (+ signature) → server in the request attribute `link_server`; pair with `throttle:bearer,N,60` |
| `ban.check` | `BanCheckMiddleware` | blocks banned users; `ban.check:sign-in` (a route) / `ban.check:surface` (`/wire`, for a `SignInSurface`) stay open to a guest on a banned address and replace the bare default-group entry, as `throttle:` does (`app/Core/Modules/Auth/AGENTS.md` §5) |
| `maintenance` | `MaintenanceMiddleware` | maintenance mode gate; open while closed: `/login`, `/social/*`, `/wire` for the sign-in surfaces only (`/live` is not: staff pass by role, guests are closed out) |
| `page.permissions` | `Page\...\PagePermissionsMiddleware` | per-page ACL |
| `site_mode` | `SiteModeMiddleware` | site-mode gate |
| `idempotency` | `IdempotencyMiddleware` | in the static table; `IdempotencyServiceProvider` re-registers the same alias at boot. The key comes from the `Idempotency-Key` header or, for a plain HTML form, the hidden field `IdempotencyMiddleware::FIELD` (`_idempotency_key`, a fresh random value per rendered form) — a double submit is answered with the first response (`Idempotent-Replay: true`, a redirect with its `Location`); the fingerprint covers form fields and uploaded files; a refused form (4xx) is not stored, so the corrected one runs with the same key; a conflict is the site's 409 page for a form, the JSON envelope for the header. Stored answers are scoped by who asks: API key → bearer → signed-in user id → guest session id, so one user's key never returns another's answer (nobody to scope by → no idempotency; signing in changes the scope); a guest session keeps answers up to 64 KB for at most an hour; the query string is part of the fingerprint |

| Group | Members |
|---|---|
| `default` | `request.id`, `maintenance`, `throttle`, `ban.check` — always merged first, on every route; on a route with `token` / `api.auth`, `ban.check` moves right after it (`banCheckAfterTokens`) |
| `web` | `csrf`, `throttle` |
| `api` | `throttle`, `ban.check` |

Resolution order (`HandlesMiddlewareResolution::gatherMiddleware`):
1. `default` group ++ route middleware.
2. Global `csrf` **unshifted to the front** iff the route accepts an unsafe method AND `csrf`/`token` is not already present AND not excluded AND it is not a stateless `api/v1/*` or `oauth/*` route without `auth`.
3. Exclusions filtered → groups expanded → exclusions filtered **again** (catches group members) → exact-string dedupe (first wins; `can:a` vs `can:b` both survive).
4. Resolved to closures, cached per route name for the request.

- Add one: implement `Contracts/MiddlewareInterface`, then `router()->aliasMiddleware('name', Class::class)` in a provider's `boot()`, or add to `Router::$middlewareAliases` for core.
- Params via colon: `can:admin`, `can.any:a,b` → passed as `handle($request, $next, ...$params)`.
- ✅ `->middleware(['can:admin', 'csrf'])`  ❌ `->middleware('throttle')` on a route already in `default` (deduped, but noise).
- Never in middleware: DB writes, session mutation on GET, echo/exit, or returning non-`Response`. A class not implementing `MiddlewareInterface` throws `InvalidArgumentException` at dispatch.

## HTTP semantics

- GET/HEAD/OPTIONS: never mutate. `CsrfMiddleware::shouldValidateToken()` returns false for them, so a mutating GET is unprotected. The one sanctioned exception is a payment notification: `GET /api/payments/{gateway}/webhook` and `GET /api/lk/handle/{gateway}` may credit an invoice, but only for a gateway driver that declares `acceptsGet()`, only after the driver's signature check, and always with `Cache-Control: no-store`; every other GET there is answered 405 by the handler.
- CSRF required on POST/PUT/PATCH/DELETE unless the route is `token`-guarded or stateless `api/v1/*` / `oauth/*`.
- `Route::__construct` auto-appends `HEAD` whenever `GET` is present.
- 404: no compilable match, no compiled-matcher fallback, no dynamic match → `response()->error(404, __('def.page_not_found'))`. Under `/admin` a guest gets 401 instead (the admin routes exist only for an admin, so the page asks to sign in; the theme's 401 page offers it, and signing in reloads the address as a full page: `softRefresh` in `flute-ui-wire.js` never morphs between the site and the admin shell).
- 405: Symfony's `MethodNotAllowedException` is caught and folded into the same 404 path — the router does **not** emit a bare 405. The one deliberate 405 is `Router::page`: `GET` carrying `?_action` is rejected before dispatch (CSRF cannot cover GET).
- Redirect: `router()->redirect('/old', '/new', 302)` registers a GET-only closure route.
- Force HTTPS (`app.force_https`, Settings → Security, off by default): the first thing `dispatch()` does on an installed site is `ForceHttps::target()` — a request `isSecure()` calls plain (trusted proxies, private peer behind an https `app.url`) gets 301 (GET/HEAD) or 308 to the same path over https; `/health*` and `/install*` are never moved, and nothing moves while `app.url` is not https.
- The compilable table is matched before the closure table, whatever the registration order: a one-segment closure route loses to the `/{slug}` page fallback. `router()->view()` (a module's `Resources/pages`) therefore routes to `ViewController::show` with `view`/`viewData` defaults, not a closure (`tests/Integration/Core/Router/ViewRouteTest.php`); give any other one-segment route a class action too.

## Route names and URLs

- Every route gets an auto-name `route_<md5(uri.methods)>`; `->name('x')` / attribute `name:` renames it — the `afterModifyCallback` removes the old key from all five collections and re-adds under the new one.
- Generate: `route('profile.show', ['id' => 1])` → `router()->url()`; throws `Exception("Route 'x' not found.")` on unknown name. `url('/path')` builds a plain `UrlSupport`, no name lookup.
- **Duplicate names are reported**: every registration passes `HandlesRouteRegistration::reportRouteNameCollision()`. Re-registering the exact same target (same path + methods + `_controller`) is silent; anything else throws `LogicException` when `is_debug()` and logs `logs('router')->error(...)` otherwise — outside debug only once the tables are built (a compiled-file miss, a 404, `/admin`, the sitemap, `route:list`), not on a request answered from the record. The collection still overwrites — the report tells you which two routes fight over the name.
- Renaming a name breaks every `route()` call, `ActiveRouter::isRoute()` check and the compiled matcher cache — grep before renaming.

## Caching

Two layers; the compiled matcher is bypassed when `is_debug()`, the definition cache only shortens its TTL:

| Layer | Where | Staleness |
|---|---|---|
| Route definitions (reflection output) | `cache()` key `route_loader_defs_v1_*` (built by `AttributeRouteLoader::buildDirectoriesCacheKey()`) / `route_loader_class_defs_v1_*`, TTL 86400 (30s in debug) | key carries a fingerprint in every environment: `ControllerScanner::directoriesFingerprint()` = path+mtime+size of every PHP file under the scanned dirs, `classFingerprint()` = stat+sha1 of the class file and its parents. Adding/editing/removing a controller lands on a new key, so no `cache:clear` is needed. Blind spot: a same-second, same-size in-place edit is not seen by the directory fingerprint |
| Compiled Symfony matcher (front table only; never in debug, for `/admin` or in a resident worker) + compiled URL generator (whole table) | `storage/app/cache/routes_compiled_{front,urls}_<fingerprint>.php`, `CompiledRouteDumper::named()`; the fingerprint is taken from the registration record (below), the matcher of a forced-eager router from the table itself (`CompiledRouteDumper::file()`) | never stale: a table that changed reads a file of another name, so a file written late from an older table, by a worker that has not seen a change, or still held by opcache is not matched against. Dumped after the response via `SWRQueue`; read with `include` (a file dropped mid-read is a miss, not a fatal error); corrupt file is unlinked and re-dumped; miss falls back to `UrlMatcher` |

Outside debug mode every definition list lives in ONE cache entry, `route_loader_bundle_v2` (`RouteDefinitionBundle`, each list stored as `DefinedRoutes::index()`: grouped by controller, content hash, section keys, names; written after the response through `SWRQueue`): a directory entry is valid while its `directoriesFingerprint()` holds, a class entry while the stat (mtime:size) of the files it was built from holds — no reflection, no sha1, one cache read instead of one per class and directory (2026-10-11: a request in performance mode went ~14 ms → ~9 ms together with the two changes named in `app/Core/Template/AGENTS.md` and `ModuleRegister`). What was read from a file saved less than 10 s ago is not kept under the new stat: the opcode cache may still run the old class, and the entry would otherwise outlive the edit. Debug mode keeps the per-key entries below.

Cost of the definition fingerprints in debug mode: one stat per controller file plus one sha1 per class registered by `registerAttributeRoutesFromClass()`. Measured on this tree (67 controller files in 37 dirs + 21 classes): ~5 ms per boot with a warm stat cache, ~7 ms cold.

Outside debug mode a definition list that matched the disk is taken without another stat for 30 s (`RouteDefinitionBundle::TRUST_SECONDS`), not even an `is_dir` of the scanned directories: a new or edited `#[Route]` still needs no `cache:clear`, it shows within that window. The translation manifest follows the same rule (`TranslationCache::TRUST_SECONDS`).

Rebuild: `php flute cache:clear` (wipes `storage/app/cache`). `CompiledRouteDumper::forget()` is housekeeping — it removes the compiled files nobody will read again; called by `SectionAddress::moved()`, a changed legal slug and `ModuleManager::clearCache()`. Correctness never depends on it. `warmupCompiledRoutes()` pre-dumps the front table and the URL generator under the record's fingerprint; a CLI process registers another set than a web request, so from `optimize` it names files the web does not read — the first web request dumps its own. Until 2026-10-13 the dumped file returned an array the loader refused (`instanceof CompiledUrlMatcher`), so the compiled matcher was never used; a test of it must switch `is_debug()` off (`tests/Integration/Core/SectionAddressTest.php` shows how).

**Deferred tables** (`Concerns/DefersRouteTables`; on outside debug, on the web, outside a resident worker; `Router::$deferTables` forces it either way). Registration only records: a scan is one entry (its index), a programmatic route one closure with the routes it puts under a name. Nothing builds the ~500 Symfony routes while the compiled matcher matches, `deferredRoute()` builds the matched one alone and the compiled generator links. Whatever reads a table — `getRoutes()`, a compiled-file miss, a 404, `/admin`, `followSectionAddresses()`, `restoreBootRoutes()` — replays the record first, in registration order, through the eager code, so the tables equal eager registration (`tests/Integration/Core/Router/DeferredRouteTablesTest.php`, the whole tree). The fingerprint covers each scan's hash and the controllers it skipped, every programmatic route as it stands, the section addresses and the Symfony version: another module, version, flag, address or edit is another file — nothing to invalidate, `cache:clear`/`ModuleManager::clearCache()` only drop old files. A table read during boot outside these paths costs the whole saving: use `hasNamedRoute()` / `hasRoute()` (answered from the record), not `getRoutes()->get()`, on a per-request path.

Front vs admin: admin requests match front + admin collections; front requests match front only. A route counts as admin when its URI (or group prefix) is `/admin` or `/admin/…`.

## Module routes

- Attributes are the rule for public/module HTTP controllers. All 8 core front modules that used to ship a `Routes/*.php` (Home, Page, Payments, Translation, Auth, Profile, Tips, Notifications) are attribute-only now; the files are deleted and their providers call `router()->registerAttributeRoutes([dir], $namespace)`.
- **Accepted exception — admin `routes.php`:** ~40 files in `app/Core/Modules/Admin/Packages/*/routes.php` and `app/Modules/*/Admin/Package/routes.php` are alive and required for the admin surface. They are loaded by the admin package factory, not by the attribute loader, and contain `Router::page(...)` / `Router::screen(...)` / `router()->redirect(...)` calls. Never migrate these to attributes — `Router::page`/`Router::screen` multiplex one URL across action/fragment/page controllers in a way `#[Route]` cannot express.
- **Accepted exception — config-feature-gated routes:** a route that must not be *registered at all* when a boot-time config flag is off (so hitting it is a true 404, not a guarded 200/403) cannot be a static `#[Route]` attribute — attributes have no conditional. Kept programmatic, inline in the provider's `boot()` (never a separate `Routes/*.php` file): `AuthServiceProvider::registerFeatureFlaggedRoutes()` (`app.auth_enabled`, `auth.reset_password` gate `/login`, `/register`, `/forgot-password`, `/reset/{token}`).
- **Accepted exception — order-sensitive catch-alls:** attribute scan order across controller files is filesystem-dependent, not controlled. A route whose pattern overlaps a sibling route's pattern (e.g. Profile's `/profile/{id}`, `/profile/{id}/mini`, `/profile/search/{value}`, which overlap each other and the literal `/profile/settings`, `/profile/cosmetics/*` etc.) must keep its original relative registration order — the router has no route priority, first-registered wins (see "Never" below). These stay programmatic, registered after the attribute scan, in `ProfileServiceProvider::registerProfileLookupRoutes()`.
- `Router::page($url, PageClass)` (`AdminPanel::addPageRouterMacro`) registers one `any()` route with `['can:admin','csrf']` that multiplexes: `POST ?_action` → `ActionController`, `GET ?_fragment` → `FragmentController`, plain GET → `PageController`, `GET ?_action` → **405**.
- `Router::screen($url, $screen)` is the legacy Yoyo equivalent, same middleware.
- Register your own verbs with `Router::macro('name', fn …)` (`MacroableTrait`); guard with `Router::hasMacro()`.

## Debugging

1. `php flute route:list` — name, methods, URI, action, middleware for every registered route.
2. `php flute route:detail <path>` — **every** route with that exact URI, one table each, prefixed by `N routes share the path …` when there is more than one.
3. Wrong middleware order → dump `gatherMiddleware()`; check the global-`csrf` unshift and the double exclusion pass.

## Never

- Never add a `routes.php` for a public module controller — attributes only.
- Never register a route inside a controller or a Blade view.
- Never rely on registration order for overlapping patterns without registering catch-alls (`/{slug}`) last; there is no `priority`.
- Never mutate state in a GET handler or in middleware on a safe method.
- Never `exit`/`die` in a middleware or controller — the dispatch pipeline and `RoutingFinishedEvent` are skipped.
- Never hand-edit `storage/app/cache/routes_compiled_*.php`.

## Known gaps (confirmed)

- `Annotations/RateLimit` is **declarative only**: nothing reads it back, so it enforces nothing, and nothing in the repo carries it. Real limiting comes from the `throttle` alias (`RateLimiterMiddleware`).
- `Annotations/Middleware` carries only `getMiddleware()`; class-chain merging is done by `AttributeRouteLoader::getInheritedClassMiddleware()`.
- `Router::$middlewareGroups['web']` (csrf + throttle, expanded in `gatherMiddleware()`) is named by one core route, `wire.action` (POST `/wire`); `['api']` by none. Everything else rides `default` + explicit aliases.
- Wire answer size: the events of a `POST /wire` answer ride in `HX-Trigger`. A client that sends `X-Wire-Accept: body` (`flute-ui.js` does, for its own fetch and for htmx requests to `/wire`) gets them as the JSON **body** with `X-Wire-Events: body` + `HX-Reswap: none` once the header would pass 1 KiB (`WireEngine::answer()`; nginx's default buffer holds 4 KiB for **all** headers of an answer, and the others take over 2); `HX-Redirect` / `HX-Location` stay headers. The Studio shell (`studio-wire.js`) sends it too: Apache with mod_fcgid answers 500 to a header line past 8 KiB, and the theme state alone is about that. A client that does not send it (a script of its own) keeps getting the header whatever the size — a surface that can answer with a long `replace()` must be called through `flute-ui.js` or send the header and read the body itself. The admin hosts (`/admin/ui/action`) still answer in headers only.
- Wire client notes (`Template/Resources/js/flute-ui.js`): the endpoint is read from `<meta name="wire_url" content="{{ route('wire.action') }}">` (standard theme `partials/head-meta`, admin shell; `/wire` when the page has none). A fragment answer carries an `ETag` of its markup; an element that polls (`hx-trigger="every 10s"` on a `route('wire.fragment')` address) sends it back as `If-None-Match`, the server answers **304 with no body** and nothing is swapped — focus, scroll and motion stay (`WireFragmentController::conditional()`). Markup that differs on every render (a token, «3 seconds ago») never matches. After `flute:redirect {soft: true}` the pressed button is morphed too (its label follows the new state). Under `<head hx-head="append">` a `<title>`, `<meta name|property>`, canonical or `hreflang` alternate link of the next page replaces the one in place instead of piling up. `\<` in Markdown is the character `<` (`Markdown\Containers::inlineEscapeSequence`) — the admin editor writes it before anything that looks like a tag.

## Homepage cache warmup

- `php flute optimize --warm-home` renders the configured homepage in an isolated anonymous process in performance mode. It prepares the default desktop variant for 30 seconds. Prepared responses go through the booted cache read so the request’s address block and maintenance state are checked.
