# app/Core/Api — the public REST contract

PHP style: `app/AGENTS.md`. Routing/middleware mechanics: `app/Core/AGENTS.md`. Tests: `tests/AGENTS.md`.

## Scope

Public API surface = anything served under `/api/v1/*` (plus `/oauth/*`) — the envelope, field names, error `code` strings, scope names, ability names, status codes.
`POST /api/mcp` (MCP server, JSON-RPC bodies instead of the envelope) is served by the private module implementing the AI contract (rules in its own `AGENTS.md`); an unknown `/api/*` path answers the envelope 404 `not_found`, never the HTML page.
It is a contract because integrations are minted against it: `ScopeRegistry` derives grantable scopes from registered resources, `/api/v1` discovery and `/api/v1/openapi.json` are generated from the same registry, and issued API keys store scope strings verbatim. Rename a resource → every existing key silently loses access.

## Adding an endpoint

1. **CRUD?** Do not write a controller. Subclass `Resource/AbstractEntityResource`, declare `entity()`, `name()`, `fields()` (`FieldSpec`), then `api()->resource(new MyResource())` from the module's `boot()`. `ResourceApiController` serves index/show/store/update/destroy and the `<name>:read|write` scopes appear automatically.
   - Part of the table only (listed, published, the caller's own): override `protected function constrain(Select $select): Select` — `return $select->where('listed', true);`. It narrows the list, its `total` and every read by id (`show`, `update`, `delete` answer 404 for a row left out); every read starts from `$resource->select()`. No entity subclass as a workaround (`tests/Integration/Core/ApiResourceConstrainTest.php`).
2. **Non-CRUD:** controller extends `Http\Controllers\ApiController`, `#[Route(uri: '/api/v1/…', middleware: [...])]`; core controllers are registered in `Providers/ApiRoutesServiceProvider` (order matters — static paths before `/api/v1/{resource}`), module controllers via `#[Route]` autoscan.
3. **Pick the guard**: machine key → `'token'` + `'scope:users,read'` (static path) or `requireScope($request, $name, ScopeRegistry::READ)` (path-segment resource). End user → `'api.auth'` + `requireAbility($request, TokenAbilities::PROFILE_READ)`; register new abilities with `api()->ability('store:read', 'Read the store')`.
4. **Always add** `'throttle:ip,N,60'` to the route.
5. **Body**: wrap the handler in `return $this->respond(fn () => …);` and return `ApiResponse::ok(...)` or throw `ApiException::*`. Never build a JsonResponse by hand.
6. **Reserve name collisions**: `ResourceApiController::RESERVED` (`config`, `resources`, `auth`, `docs`, `openapi.json`, `webhooks`) 404s — a resource may not take those names.
7. **Test** under `tests/` (`Unit` for resource/serialize/hydrate, `Integration` for the route).

## Response envelope — binding

Every JSON body is exactly `{data, meta, errors}` (`Envelope/ApiResponse::toArray()`). No other top-level key. No bare array, no `success` flag.

| Case | Body | Status |
|---|---|---|
| Success | `{"data":{"id":1,"name":"x"},"meta":{},"errors":[]}` | 200 (201 on create) |
| Paginated | `{"data":[…],"meta":{"page":1,"per_page":25,"total":312},"errors":[]}` | 200 |
| Error | `{"data":null,"meta":{},"errors":[{"code":"validation_failed","message":"Validation failed.","details":{"errors":{…}}}]}` | see table |

- Deletes return `{"deleted":true,"id":"7"}`; `errors` is a **list** (multiple errors possible) even when it holds one.
- Pagination inputs: `?page=`, `?per_page=` (default 25, hard max 100), `?sort=col` / `?sort=-col` (allow-listed by `sorts()`, else `defaultSort()`, which may carry its own `-`), `?filter[col]=v` (allow-listed by `filters()`, scalars only). Unknown filters are dropped, not rejected.

## Status codes

| Situation | Code | `code` |
|---|---|---|
| Read / update ok | 200 | — |
| Created, token issued | 201 | — |
| Malformed / empty writable payload | 400 | `bad_request` |
| No / invalid bearer token | 401 | `unauthorized`, `invalid_token`, `invalid_credentials` |
| Missing scope, ability, permission; blocked or unverified account | 403 | `insufficient_scope`, `insufficient_ability`, `forbidden` |
| Unknown resource/field/id; feature disabled | 404 | `unknown_resource`, `unknown_field`, `not_found`, `feature_disabled` |
| Operation not opted in (`allowsCreate/Delete` false) | 405 | `method_not_allowed` |
| Token limit reached; idempotency-key reuse mismatch or in-flight | 409 | `token_limit_reached`, `idempotency_conflict`, `verification_not_required` |
| Validation, read-only/sensitive/non-scalar field | 422 | `validation_failed`, `not_writable`, `sensitive_field`, `unsupported_value` |
| Rate limited | 429 | `too_many_requests` (+ `Retry-After`) |
| Unhandled `Throwable` | 500 | `server_error` |

Add a new `code` only via a named `ApiException` factory. Codes are part of the contract.

## Scopes, abilities, keys

- **Scopes** (`Scope/ScopeRegistry`) gate machine `ApiKey`s over resources: `<resource>:read` / `<resource>:write`, generated — never hand-written. `write` implies `read`. A key with `scopes = null` (pre-scope legacy) reaches **nothing** under `/api/v1`.
- **Abilities** (`Auth/TokenAbilities`, `TokenAbilityRegistry`) gate a user's personal access token acting on its own behalf; `'*'` is implicit and never registered. A token may never mint a child stronger than itself (`TokenAbilities::intersect`) or outliving it. `auth/session/exchange` (CSRF, the password when the account has one) caps abilities at `defaults()` and life at `api.auth.session_token_ttl`; `logout {all}`, `password` and `refresh` need `tokens:manage`; OAuth codes and refresh tokens are spent by a `DELETE` that must hit one row; a refresh grants only the scopes the client still has, and narrowing a client or replaying a code revokes access and refresh tokens together (a replay: everything that user holds from the client, and only when the replay carries the client's secret or PKCE verifier — a spent code alone revokes nothing). A token minted without explicit abilities gets `api.auth.default_abilities`, else every registered ability minus `TokenAbilities::PRIVILEGED` (`webhooks:manage`) — never `'*'`. Webhook management also requires `admin.boss` (events are site-wide); user-supplied outbound URLs go through `Resilience\PublicHost` (resolve A+AAAA, reject non-public) at save *and* send time, with redirects off.
- **Permissions** are the third axis: `ApiActor::hasPermission()` (`admin.boss` grants all); `readAbility()`/`writeAbility()` decide who may *grant* a scope, not who may call.
- A module declares a scope by registering a resource — that's it. Never append to a scope list by hand.
- **`config.sensitive:write`** (`ScopeRegistry::SENSITIVE_CONFIG`) — the one fixed scope. A config field the admin guards with a confirmed login is declared `FieldSpec::…->elevated()`; a key cannot confirm a login, so `PATCH /api/v1/config/{ns}` writes such a field only when the key also holds this scope, else the whole batch answers 403 `insufficient_scope`. Granting it needs `admin.boss`; the key form offers it as its own row (no read level) and the read/full presets never include it.
- **Actions**: every registered capability (`Ai\Capabilities\CapabilityRegistry`) is callable by a key at `POST /api/v1/actions/{capability}/{method}` with `{"args": {…}}` (`Http/Controllers/ActionApiController`; `token`, `throttle:bearer,60,60`, `idempotency`). Scope `actions.<capability>:read` for methods without `writes`, `:write` for the rest (listed by `ScopeRegistry`, offered in the key matrix group "actions"); the method's `permission` is checked against the key; `approve: true` = `Idempotency-Key` required + audit `api.action.call`. A method that reads `user()->getCurrentUser()` gets nobody while `app.api_synthetic_user` is off: one a key may call asks `Authorization\Actor` instead (`can()`, `mayEditAccount()`, `mayManageRole()`, `rank()`, and `account()` — the key's owner — for a write that must name an admin). Test `tests/Integration/Core/ApiActionRouteTest`.
- **Keys**: minted in `Admin/Packages/ApiKey` (`ApiKeyMinter::mintInto`) — plaintext exists for one round-trip, only `sha256:` hash is stored, revoke = `isActive = false` (key stays for the audit trail, `findByPlainKey` refuses it). `ApiKeyScopes::sync*` intersects with `grantable()`, so a crafted POST cannot grant past the creator's own permissions. A key cannot: act as a user, use abilities, or reach a resource whose scope it lacks even holding `admin.boss`. On roles and accounts it acts with its owner's rank (`ApiActor::outranks()`: `admin.boss` passes, no owner or a deleted one refuses, rules in `app/Core/Modules/Auth/AGENTS.md`); a resource refuses such a write in `authorizeWrite()`, before `hydrate()`, with `ApiException::outranked()` (403 `forbidden`); `AbstractEntityResource::write($entity, $authorize, $write)` runs both, and `RoleResource` runs them under the rank lock with the role's rank read again. A key whose owner is blocked is refused by `token` (403).

## Versioning and compatibility

- Path-versioned (`/api/v1`); there is no header negotiation and no v2 shim. Breaking a v1 shape means breaking every live key.
- **Breaking** (do not do it in v1): removing/renaming a field, `name()` of a resource, or an error `code`; changing a `FieldType`; adding/tightening a validation rule on an existing field; flipping a field to `sensitive()`/`locked()`; turning `allowsUpdate()` off; narrowing `filters()`/`sorts()`.
- **Additive and safe**: a new field, a new resource, a new ability, a new optional query param, a new error `code` on a new failure path, widening `filters()`/`sorts()`, enabling `allowsCreate()`.
- **Deprecate** by `describe()`-ing the field as deprecated (it surfaces in `/api/v1/resources` and the OpenAPI spec) and keeping it served; drop it only in a new path version.

## Input

- Validation lives in the resource: `FieldSpec::rules()` → `rulesFor($payload)` → `FluteValidator` in the controller, before hydration. Do not validate ad hoc inside a handler.
- Never trust from the body: `id`, ownership/foreign keys, `roles`, balance/money, `verified`, anything not marked `->writable()`.
- **Mass-assignment rule**: only `AbstractEntityResource::hydrate()` may write an entity from a payload, and it writes strictly the `writable()` allow-list; unknown/read-only keys are ignored, not errors. Never `$entity->{$key} = $value` from a request. A field that needs more than the scope carries `->ability('perm')`, checked against the key on every write (`ApiController::requireFieldAbilities`, 403 `forbidden`): `auth.default_role` and a user's `approved` need `admin.boss`, as in the admin.
- Reads project through `serialize()`: sensitive fields are **omitted**, never masked-and-shipped.
- Write-only secret: `FieldSpec::...->sensitive()->writable()` (e.g. `app.steam_api`) is accepted on write, never read back, and the write response reports it as `masked`. Post-write side effects go in the resource's `afterWrite()` and are echoed as `effects` (setting `steam_api` auto-enables Steam sign-in).

## Rate limiting and abuse

- Per-route `throttle:ip,N,60` (`RateLimiterMiddleware`): 120/min reads, 60/min writes, 10/min login, 3–5/min password/2FA paths. On `/api/v1/*` and `/oauth/*` the refusal is the standard envelope (`too_many_requests`, 429) with `Retry-After` + `X-RateLimit-*`; the same middleware on an HTML route keeps `BaseMiddleware::respondWithError` (error page / `{"error": …}`), so branch on the path, never break that side.
- A request with a valid token answers for its own account's block, not for its address: on a route with `token` / `api.auth` the router runs `ban.check` right after it, and `ban.check` passes whatever they authenticated (`api.auth` refuses a blocked account, `token` a key of a blocked owner). Without a valid token the address is checked; routes a guest needs to sign in to an existing account carry `ban.check:sign-in` (`/api/v1/auth`, `auth/login`, `auth/two-factor`, `auth/social`, `auth/social/{provider}/start`, `auth/social/exchange`, `/oauth/token`); registration and verification stay unmarked.
- `IdempotencyMiddleware` (alias `idempotency`, in the canonical `Router::$middlewareAliases` map) is opt-in per route and carried by the generic writes `api.v1.resource.store|update|destroy`. Attach it to any new unsafe route **except** credential/token issuance — the store snapshots the response body, and a replayed token response would persist a plaintext secret. Inert unless the request is POST/PUT/PATCH/DELETE *and* carries `Idempotency-Key`: replay returns the stored response + `Idempotent-Replay: true`; key reuse with a different fingerprint → 409 `idempotency_conflict`. Only answers below 400 and up to 1 MB (64 KB, one hour for a guest session) are stored — a refused request runs again. Cache read failure fails **soft** (passes through); the in-flight lock fails **safe** (409).

## Never

- ❌ a GET that mutates — anonymous GETs are served from `PageCacheStore` and only unsafe methods are idempotency-guarded.
- ❌ returning an entity, ORM object or `toArray()` of one · ✅ `$resource->serialize($entity)`.
- ❌ `new JsonResponse([...])` in an API handler · ✅ `respond()` + `ApiResponse` / `api()->ok()`.
- ❌ leaking internals: exception messages, SQL, stack traces — `ApiController::respond()` logs the `Throwable` and answers `server_error`. Keep it that way.
- ❌ enabling `allowsCreate()`/`allowsDelete()` on a resource whose creation/removal has domain logic (password hashing, roles, ledgers, cascades).
- ❌ checking permissions instead of scopes on `/api/v1` — a broad permission must not bypass a missing scope.
- ❌ logging or persisting plaintext keys/tokens.

## Known gaps (confirmed)

| Gap | Workaround |
|---|---|
| `ApiKey` has no expiry column (only `isActive`); PATs do have `expiresAt`. | Rotate keys manually. |
| Consent with the site's documents is asked only at sign-up: `POST /api/v1/auth/register` needs `legal_consent: true` while `GET /api/v1/auth` lists `consent_documents` (422 `validation_failed` without it; journaled as `register`). Token logins — `auth/login` (`verifyCredentials()`), `auth/two-factor`, `auth/social/exchange` — open no session and are not gated: an account that never accepted, or accepted an older edition, still gets a token. Password `auth/login` and `auth/register` follow the site's sign-in: closed when `StandardAuthMiddleware::standardAuthAllowed()` is false or the site asks for a captcha there (unless `api.auth.captcha_exempt`), and they run `LoginValidatingEvent` / `RegisterValidatingEvent`. | Ask for consent in the client and send the user through the web login when the site needs every account covered. |
| Throttle keys default to IP — one shared NAT exit burns the budget for every key behind it. | Machine-credential routes use `throttle:bearer,N,60` (one budget per bearer token; falls back to IP without one) — the GameLink routes do. |
| The in-flight lock of `IdempotencyMiddleware` and the GameLink signature replay guard go through `Resilience\Locks`: atomic across hosts only on a Redis cache (`SET NX EX`); on any other cache driver the lock is a file of one host. A stored idempotent response still lives in the cache and the middleware fails soft on a cache read error. | Multi-host deployments run the Redis cache driver. |

## GameLink (game-server plugins)

`/api/v1/link/*` is a second machine surface: a game server is named by the key id of its connect token (`ServerConnectTokenService`), not an API key — no scopes, the token *is* the server and never travels. Protocol, error codes and payloads: `GameLink/PROTOCOL.md` (source of truth for plugin authors; change it together with the code). Guard: `LinkApiController::linkServer()` — one mode, PROTOCOL.md §1.1: `X-Flute-Key` + timestamp + nonce + HMAC signature, never a bearer; the key id lives in `servers.connect_key_id`, set by `ServerConnectTokenService::activate()`; `LinkGuard::claimed()` is the one lookup of "which server does this request name", used by `link.sign` too, which signs every answer (§1.2). A module route a plugin calls puts `link.sign` first in its middleware list. Charge endpoint requires `Idempotency-Key`. Identities are parsed against the server's auth mode (`LinkIdentity::parseFor`); login-url / charge / acting-as-account go through `trustedIdentity()` (`403 identity_unverified` for offline names without an auth plugin). Sign-in links (`LinkAccounts::loginUrl()`, also the menu button) need the server's `link_allow_login`, a used `link_codes` row of that account and identity, and no `admin*`/`moderation.*` permission; `/link/login/{token}` GET only shows a confirm page and marks the session, the CSRF-guarded POST spends the token under `Locks` and marks the session `SESSION_FROM_GAME`, which `auth/session/exchange` refuses.
Linking is two-step (PROTOCOL.md §7.1): `/link/accounts/link` only claims the code (`LinkClaims::claim` stores identity + `LinkMergePreview` on the `link_codes` row, answers `pending: true`); the owner confirms/rejects on the site (`LinkClaims::confirm/reject`, wire actions on `profile.edit`). Every transition locks the code row (`FOR UPDATE`) and is idempotent; confirm/reject write `audit_logs` (`gamelink.link_confirmed|rejected`) and tell the game via `message.player` when the server reports it. Never link from the API directly.
Site side: `ProfileLinkBlock` (profile settings → Linked accounts) renders identities, the code steps, the pending claim card (`profile-claim.blade.php`) and the last result; `LinkAccounts::link()` keeps the in-game nickname in `player_identities.meta.name`. While a code or claim waits, `profile-edit.js` polls the fragment and swaps only when `data-gamelink-waiting="<code>:<code|claim>"` changes; `[data-countdown]` ticks locally.

Play time: after `LinkLiveState::put()` the sync hands the roster to `Players\PlayerPresence` (`reconcile()` on a full list, `seen()` on `full: false`) inside a try/catch — a failure is logged as `gamelink.presence.failed` and the plugin gets its normal answer. This is the one place a sync creates `Player` rows. `stats.connected_seconds` and a `player.quit` duration are never written as play time. Contract and tables: the play-sessions row in `app/Core/Api/GameLink/AGENTS.md`.

Site → server writes go through `Servers\GameActions::send()` (vocabulary `Servers\GameAction`, dedupe key, result event `CommandDeliveryFinished`) — the seam row is in `app/Core/Api/GameLink/AGENTS.md`. `next_sync` is `min(5 with commands or a pending queue, gamelink.populated_interval = 10 with players, 30 idle, LinkLiveState::hotInterval())`, never below `gamelink.hot_min_interval` (2). The sync keeps `platform.capabilities.groups[]` (≤ `gamelink.groups_max`, `null` when the plugin does not send it) and a validated `players[].stats` (counters, `score`, `team`) in `LinkLiveState`. Finished deliveries are pruned after `retention.command_deliveries_days` (90).

## Contract tests

The envelope is pinned by the unit suite; a change that breaks the published shape must fail there first.

- `tests/Unit/Core/Api/ApiEnvelopeContractTest.php` — success/created/paginated/delete/error bodies, `errors` as a list, and the full `code`+status table over the `ApiException` factories.
- `tests/Unit/Core/Api/ApiControllerRespondTest.php` — what `ApiController::respond()` emits for a plain return, an `ApiResponse`, an `ApiException`, and an unhandled `Throwable` (500 `server_error`, message not leaked).
- `tests/Unit/Core/Api/ResourceQueryPaginationTest.php` — `meta` = {`page`, `per_page`, `total`}, per_page default 25 / max 100, offset math, sensitive+hidden fields omitted, unknown filters and sorts dropped.
- `tests/Unit/Core/Router/RateLimiterApiEnvelopeTest.php` — the 429 envelope + headers on the API surface, and the untouched HTML branch elsewhere.
- Doubles live in `tests/Support/Api/` (no DB: the resource's entity is a query double, rows are a bare `ActiveRecord` subclass).
