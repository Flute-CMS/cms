# Flute GameLink — protocol v1

Contract between a Flute site and a game-server plugin (FluteMCLink ≥ 1.1, the CS2 plugin, anything else).
This file is the source of truth: plugins are written against it, the site implementation follows it.
Site code: `app/Core/Api/GameLink/*`, controllers `app/Core/Api/Http/Controllers/GameLink*Controller.php`.

The plugin always calls the site (outbound HTTPS only, no open ports on the game server).
The site never calls the plugin: everything the site wants done travels as a **command** in the next sync.

## 1. Transport

- Base: `<site>/api/v1/link`. JSON in, JSON out, UTF-8.
- Every response is the core envelope: `{"data": …, "meta": {}, "errors": []}`. On error `data` is `null` and
  `errors` is a list of `{"code", "message", "details"?}`. Branch on `code`, never on `message`.
- Times in responses are ISO-8601 UTC (`2026-09-23T12:00:00+00:00`). Event `at` accepts ISO-8601 or unix seconds.
- Money is a decimal number with at most 2 fraction digits (`12.5`, `"12.50"` also accepted).

### 1.1 Authentication

The per-server token `flute_srv_<48 hex>` from Admin → Servers → server → **GameLink** never travels. The plugin
derives a key from it and signs every request; the site finds the server by the key id and checks the signature.
There is no server id in requests and no `Authorization` header. Resetting the token in the admin kills the old key
immediately.

Every request carries:

```
X-Flute-Key:       <32 lowercase hex>           key id, below
X-Flute-Timestamp: 1790000000123                unix time in MILLISECONDS, strictly increasing per plugin process
X-Flute-Nonce:     0123456789abcdef0123456789abcdef   16–64 chars of [A-Za-z0-9_-], fresh for every request
X-Flute-Signature: sha256=<64 lowercase hex>
```

```
K         = lowercase_hex( sha256( token ) )          # 64 ASCII chars — exactly what the site stores
keyId     = first 32 chars of lowercase_hex( sha256( K ) )
bodyHash  = lowercase_hex( sha256( raw_body ) )       # raw bytes as sent; empty body → sha256("")
message   = timestamp + "\n" + METHOD + "\n" + path + "\n" + bodyHash + "\n" + nonce
signature = "sha256=" + lowercase_hex( hmac_sha256( key = K (ASCII bytes), data = message ) )
```

- `METHOD` upper-case. `path` = the request target exactly as written on the HTTP request line: path **plus**
  `?query` when present, including a sub-directory prefix if the site lives in one
  (`/api/v1/link/menu?identity=steam%3A76561198000000001&locale=ru`).
- The key id is one-way: it names the server and reveals neither `K` nor the token.
- The nonce is signed, so nobody on the way can move the nonce of one request to another and hand the plugin the
  signed answer (§1.2) of a different request.
- Accepted skew: ±60 s against site time. Each signature is accepted once (replay guard). Two requests in the same
  millisecond → bump the timestamp by 1.
- Unknown, malformed or revoked key id, or a switched-off server → `401 unauthorized`; signature or nonce missing,
  wrong, stale or replayed → `401 invalid_signature`.

Test vector — token `flute_srv_000000000000000000000000000000000000000000000000`, timestamp `1790000000000`,
nonce `0123456789abcdef0123456789abcdef`, `POST`, path `/api/v1/link/sync`, body `{}`:

```
K         = cbe3cc46f0b79ea16de4264ea3ab137794211a5c110fe019f61da62e1bc91e6c
keyId     = 198d655d2b718c74ee009a316dccfb17
bodyHash  = 44136fa355b3678a1146ad16f7e8649e94fb4fc21fe77e8310c060f61caaff8a
signature = sha256=509dbb33cb45c3632c295cbc3d9aed2784d5184729aa4210a11be4aa8aa88a29
```

(pinned by `tests/Unit/Core/Api/GameLink/LinkSignatureTest.php`)

### 1.2 Signed answers

Some plugin platforms do not check the site's TLS certificate (Oxide and Carbon for Rust), so whoever sits between
the server and the site could answer a sync with commands of their own. Every answer to a known key id is therefore
signed with the same `K`, which never travels: the usual status code, and this body instead of the usual one:

```json
{"signed": "{\"ok\":true,\"data\":{…}}", "signature": "sha256=<64 lowercase hex>"}
```

```
signature = "sha256=" + lowercase_hex( hmac_sha256( key = K, data = "response\n" + nonce + "\n" + status + "\n" + lowercase_hex( sha256( signed ) ) ) )
```

- `signed` is the usual body as one JSON string: verify the signature over its bytes (UTF-8, after unescaping the
  outer JSON), **then** parse it. `status` is the HTTP status as decimal digits. `nonce` is the request's own.
- Errors and `429` are signed too. An answer to an unknown or revoked key id is not (the site has no key): the
  plain `401 unauthorized` body.
- A signed `401` or `429` proves only that the site wrote it, not that it answers the plugin's own request: anybody
  can send the site a request with the plugin's key id and nonce and get one. A plugin treats them like a network
  error (keep the queue and the events, back off, report) and never drops its queue or configuration because of one.
  Any other answer needs a request that passed §1.1, so a signed `400` / `422` really is the site refusing that request.
- An answer without a valid signature is a network failure: the plugin runs nothing from it, keeps its queue and
  backs off. The one exception is a plain `401`, which it may report to the admin as "key rejected" — still
  running nothing.
- The signature is carried in the body because some platforms hand a plugin only the status and the body.

Test vector — the token of §1.1, nonce `0123456789abcdef0123456789abcdef`, status `200`, `signed` =
`{"ok":true,"data":{}}`:

```
sha256(signed) = 4abf9b7abadb46bb07b55d2551254999420515d76e9d5f6542407e892f731d60
signature      = sha256=62e84f9e7f19ab2ae80abdd78c0f2841f5f5571eedec5f5091028e4b16a20edd
```

### 1.3 Rate limits

Keyed by key id (one budget per server, never per IP — many servers share one host). Per route, per minute:
sync 120 · commands/ack 240 · events 120 · players 240 · menu 240 · menu/action 120 · accounts/* 60 ·
balance/charge 60. Over the limit → `429 too_many_requests` + `Retry-After`. Link-code redemption is additionally
limited to **5 attempts per player identity per minute**.

### 1.4 Error codes

| HTTP | code | when |
|---|---|---|
| 400 | `bad_request` | malformed JSON / missing field / bad identity / identity type not allowed by the server's auth mode (§2.1) / missing `Idempotency-Key` on charge |
| 401 | `unauthorized` | missing, unknown or revoked key id, or the server is switched off |
| 401 | `invalid_signature` | signature or nonce missing, wrong, stale or replayed |
| 403 | `charge_disabled` | balance charge not allowed for this server |
| 403 | `login_disabled` | in-game sign-in is off for this server, or the account is staff (§7.2) |
| 403 | `purchases_blocked` | the account has an open chargeback |
| 403 | `identity_unverified` | account action for an unverified identity on a server without an auth plugin (§2.1) |
| 404 | `not_linked` | identity is not linked to a site account |
| 404 | `feature_disabled` | the in-game menu is switched off for this server |
| 404 | `unknown_menu_item` | `item_id` not in the menu this player sees now |
| 409 | `already_linked` | identity already belongs to another account |
| 409 | `idempotency_conflict` | `Idempotency-Key` reused with a different body, or the first request is still running |
| 422 | `link_code_invalid` | code unknown, expired or already used |
| 422 | `insufficient_funds` | balance too low; `details.needed` = missing amount |
| 422 | `menu_item_disabled` | the button is disabled for this player; `details.reason` |
| 429 | `too_many_requests` | rate limited |
| 500 | `server_error` | site bug — retry with backoff |
| 503 | — (plain-text body) | `X-Flute-Restarting: 1`: the site restarts after a settings change and ran nothing of this request. Send the same request again after `Retry-After` (1 s); a player-facing call (menu action, `/link`, `/login`) repeats up to 3 times before showing an error |

## 2. Identities

A player is `{"type": …, "value": …}`; in URLs and query strings the compact form `type:value`.

| type | value accepted | site normalises to | games |
|---|---|---|---|
| `steam` | SteamID64, `STEAM_0:Y:Z` / `STEAM_1:Y:Z` (any universe 0–5), `[U:1:N]`, `U:1:N` | SteamID64 | CS2, CS:GO/Source (SourceMod), CS 1.6 (AMXX, Steam clients), Rust, GMod |
| `minecraft` | UUID with or without dashes, **not** version 3 | lower-case dashed UUID | Minecraft Java (online mode, or behind an online-mode proxy with forwarding) |
| `minecraft_offline` | version-3 UUID with or without dashes (`UUID.nameUUIDFromBytes("OfflinePlayer:" + name)`) | lower-case dashed UUID | Minecraft Java offline ("cracked") servers |
| `steam_offline` | the authid as the server reports it, `STEAM_X:Y:Z` or `VALVE_X:Y:Z` (X 0–5, Y 0–1) | upper-case, otherwise as sent | CS 1.6 non-Steam clients (ReUnion, dproto) |
| `minecraft_bedrock` (site module) | XUID in decimal, as Floodgate confirms it | decimal without leading zeros | Bedrock players through Geyser + Floodgate |
| `samp` (site module, unverified) | `<realm>:<nickname>` (realm `[a-z0-9_-]{1,32}`, default `main`; nickname 3–24 of letters, digits, `[]_$=()@.`) | lower-case, UTF-8 | SA-MP, open.mp, CR:MP |
| `rockstar` (site module) | `license:` + 40 hex, or the bare 40 hex | 40 lower-case hex, no prefix | FiveM, RedM |

- The type list is a registry, not a closed enum: a site module adds a type (`fivem`, `rockstar`, `hytale`, …)
  with its own validator. Until then the site answers `400 bad_request` for an unknown type — a plugin for a new
  platform ships together with the module that registers its type. Type names match `^[a-z][a-z0-9_]{1,31}$`;
  values without a registered normaliser must match `^[A-Za-z0-9:_.-]{1,64}$`.
- Pick the Minecraft type by the UUID the server gives the player: version 3 → `minecraft_offline`, anything
  else → `minecraft`. The site refuses a v3 UUID sent as `minecraft` and a non-v3 one sent as `minecraft_offline`.
- CS 1.6: a player is `steam` only when Steam authenticated them (ReUnion `REU_GetAuthtype() == CA_TYPE_STEAM`).
  ReUnion hands non-Steam clients `STEAM_…` ids too; those are `steam_offline`, never `steam`. The value depends on
  the server's ReUnion setup (salt), so one player may have different ids on different servers. Clients without a
  stable id (`STEAM_ID_LAN`, `STEAM_ID_PENDING`, HLTV, bots): send nothing.
- `{steam2}` in a command expands to a `steam_offline` player's authid; `{steamid}` and `{steam32}` stay empty for them.

### 2.1 Verified and unverified identities, server auth mode

`steam` and `minecraft` are **verified** — the platform (Steam, Mojang) authenticated the player. `minecraft_offline`
and `steam_offline` are **unverified** — on an offline server anybody can join under any name, so the id only says "someone typed this
name". A module registering a type says which kind it is (`register($type, $normalizer, verified: false)`).

The admin sets the server's **auth mode** (Admin → Servers → server → GameLink, setting `link_auth_mode`):

| mode | accepted identity types | account actions for unverified identities |
|---|---|---|
| `online` (default) | verified only | — |
| `mixed` | both | refused — for a server where players join with and without Steam (CS 1.6 with ReUnion) |
| `offline` | unverified only | refused |
| `offline_protected` | unverified only | allowed — the admin vouches that an auth plugin (AuthMe, LimboAuth, nLogin, …) makes every player log in to their name before the plugin reports them |

- A type that does not match the mode is `400 bad_request` on endpoints taking one identity, is dropped
  from `sync.players` (the admin server page warns while the last full sync had such players), and an event carrying one is delivered without its identity. An offline server can therefore never speak for a Mojang or Steam account — even
  if a player spoofs a UUID through a mis-configured proxy forward.
- "Account actions" = `POST /link/accounts/login-url`, `POST /link/balance/charge` (→ `403 identity_unverified`) and
  acting as the linked account in the menu (the menu renders as for a guest).
- Linking (`/link CODE`, §7.1) works in every mode: the code proves the site account, the unverified id is only
  attached to it. It never merges with the same person's `minecraft` identity: the two stay separate identities of
  one site account. Commands queued for the account are delivered by name/UUID as usual.
- Impersonation: without an auth plugin, whoever joins as `Notch` receives what was bought for `Notch` and sees
  Notch's menu as a guest — nothing more. Squatting (linking someone else's name first) is possible; the admin can
  unlink it on the site. Plugins on an offline server with an auth plugin should report a player only after the
  auth plugin's login event.
- Plugins report their own view in `platform.auth_mode` (`online` | `offline`, §3); the admin shows it next to the
  configured mode. The configured mode is what the site enforces.

## 3. `POST /link/sync` — heartbeat

Every `next_sync` seconds (site answers 5 s while commands are waiting, 10 s while players are on the server, 30 s for an empty idle one; a server the site needs to be responsive — a running match — gets 2–3 s for a while). Optional and additive: `platform.capabilities.groups[]` — up to 200 strings usable as `group.add`'s `group` on this server (omit the field if unknown, send `[]` for none); `players[].groups[]` — up to 50 groups the player holds (same rule: omitted = the plugin does not know and the site stores `null`, `[]` = none — a module that re-sends a lost group acts only on a reported list); `players[].stats` — `kills`, `deaths`, `assists`, `headshots`, `connected_seconds` (int ≥ 0), `score` (int), `team` (string ≤ 16). One sync =
report state + acknowledge commands + push events + receive new commands.

```json
{
  "platform": {"game": "minecraft", "software": "Paper 1.21.4", "plugin": "FluteMCLink/1.1.0", "auth_mode": "online",
               "capabilities": {
                 "actions": ["raw", "player.kick", "message.player", "group.add", "notify.player"],
                 "link": true,
                 "menu": {"images": true, "descriptions": true, "html": false, "qr": false, "colors": true,
                          "input": false, "max_items_per_page": 45, "max_title_len": 32}
               }},
  "full": true,
  "uptime": 3600,
  "max_players": 100,
  "metrics": {"tps": 19.9, "mspt": 12.4, "ram_used_mb": 2048, "ram_max_mb": 4096, "map": "world", "hostname": "My server", "version": "1.21.4"},
  "players": [
    {"identity": {"type": "minecraft", "value": "069a79f4-44e9-4726-a5be-fca90e38aaf5"}, "name": "Notch",
     "ping": 42, "groups": ["default"], "extra": {"com.example.ranks": {"prestige": 3}}}
  ],
  "acks": [{"id": 17, "claim_token": "9f…", "status": "done"}],
  "events": [{"type": "player.join", "at": 1790000000, "identity": {"type": "minecraft", "value": "…"}, "name": "Notch", "data": {}}]
}
```

- `full: true` — `players` is the complete online list and replaces the previous one. `full: false` — `players`
  is ignored and the last full list is kept (send `full: true` at least every 5 minutes and whenever it changes).
- `platform.auth_mode` — optional, `online` | `offline`: how the game server itself authenticates players
  (`Bukkit.getOnlineMode()`, proxy forwarding). Informational; the site enforces the admin's mode (§2.1).
- `platform.game` — lower-case game key: `minecraft`, `cs2`, `csgo`, `css`, `cs16`, `rust`, `gmod`, `fivem`,
  `hytale`, … (used for per-game menu icons and shown in the admin).
- `platform.capabilities.actions` — `raw` (console commands) plus every action name the plugin implements (§5).
  Site modules queue only what the server reported; the admin shows the list.
- `platform.capabilities.link` — the plugin has the in-game `/link` / `!link` command (§7.1).
- `platform.capabilities.menu` — present only if the plugin can render the in-game menu (§8); describes the renderer.
  Omit it and the site never offers a menu for this server.
- `acks` — same shape as §4. `events` — same shape and rules as §6, ≤ 100; a sync carrying more is refused whole
  (`400 bad_request`, nothing of it is applied) — send the rest with `POST /link/events`.
- `players[].extra` — the plugin's own data, always under the plugin's namespace key (`"flutecs2": {…}`); at most
  2 KB of JSON per player, a larger one is dropped whole. Kills, score, team go to `players[].stats`, never here.
- `match` — optional, for games with matches:
  `{"id": "c1f0…", "map": "de_mirage", "started_at": "2026-10-09T12:00:00Z", "round": 14,
  "teams": [{"key": "ct", "name": "Counter-Terrorists", "score": 8}, {"key": "t", "name": "Terrorists", "score": 5}]}`.
  `id` — string ≤ 64, unique on this server, new on every map start; without it the block is ignored. ≤ 8 teams,
  `key` ≤ 16 chars (the same value players carry in `stats.team`). Send it in every sync while the match runs:
  a full sync without `match` clears it, a `full: false` sync without it keeps the last one.
- `metrics` is free-form; the site reads `tps`, `mspt`, `map`, `hostname`, `version`, `ram_used_mb`,
  `ram_max_mb`. Online count = `players` length.

Response `data`:

```json
{
  "server_id": 3,
  "server_time": "2026-09-23T12:00:00+00:00",
  "next_sync": 5,
  "maintenance": false,
  "events": {"accepted": 1, "duplicates": 0, "rejected": []},
  "commands": [
    {"id": 18, "claim_token": "4c…", "kind": "raw", "command": "lp user Notch parent add vip",
     "action": null, "args": {}, "player": {"identity": {"type": "minecraft", "value": "069a…"}, "name": "Notch"},
     "require_online": false, "delay": 0, "expires_at": null, "attempt": 1},
    {"id": 19, "claim_token": "4c…", "kind": "action", "command": null,
     "action": "notify.player", "args": {"title": "VIP", "text": "Thanks for the purchase!"},
     "player": {"identity": {"type": "steam", "value": "76561198000000001"}, "name": "Player"},
     "require_online": true, "delay": 0, "expires_at": "2026-09-24T12:00:00+00:00", "attempt": 1}
  ],
  "data": {},
  "menu_enabled": true,
  "menu_version": "b1946ac9e5f1"
}
```

- `events` — what happened to `sync.events`, same shape as the answer of §6.
- `maintenance` — the site is in maintenance mode (plugins may show a notice, nothing else changes).
- `data` — keys added by site modules (`LINK_SYNC_CONTRIBUTOR`); unknown keys are ignored by plugins.
- `menu_enabled` — the admin switched the in-game menu on for this server; when `false` hide `!menu`/`/flute`
  entirely (§8.1).
- `menu_version` — opaque; when it changes (modules changed, admin reordered/hid/renamed items), drop every
  cached menu (§8).
- At most 50 commands per sync; ask for fewer with `"max_commands": N` (1–100) in the request.

## 4. Commands

### 4.1 Delivery rules

- Delivery is **at-least-once**. A claimed command that is not acked within 5 minutes goes back to the queue.
  Plugins MUST remember executed ids for 24 h and answer a re-delivered id with `done` without executing again.
- `claim_token` must be echoed in the ack; an ack with another token is ignored.
- `require_online: true` — the site only sends it while the player is in the last `players` list. If the player
  left meanwhile, ack `deferred`.
- `delay` — seconds to wait after receiving before executing (sequencing, e.g. after respawn).
- `expires_at` — never execute after this moment; ack `failed` with reason `expired`. The site also expires
  undelivered commands on its own.
- Placeholders are already substituted by the site — plugins execute the text as is:
  `{player}`/`{name}` player name, `{uuid}` Minecraft UUID, `{steamid}` SteamID64, `{steam2}` `STEAM_1:Y:Z`,
  `{steam32}` `[U:1:N]`, `{user_id}` linked site account id, `{command_id}` the command id.
  Substituted values have `" ' ; \ ` and control characters stripped; in a `raw` command a `{player}`/`{name}`
  outside double quotes has its spaces turned into `_`, so a nick stays one argument.
- `kind: raw` → execute `command` on the server console. `kind: action` → run the action (§5); an action the
  plugin does not implement → ack `failed` with reason `unsupported_action` (terminal, not retried).

### 4.2 `POST /link/commands/ack`

Report results between syncs (also allowed inside `sync.acks`). ≤ 100 per request.

```json
{"acks": [
  {"id": 18, "claim_token": "4c…", "status": "done"},
  {"id": 19, "claim_token": "4c…", "status": "deferred", "reason": "player_offline", "retry_in": 60},
  {"id": 20, "claim_token": "4c…", "status": "failed", "reason": "Unknown command"}
]}
```

- `done` — terminal. `failed` — retried until the command's attempt limit (default 3), then terminal;
  reasons `unsupported_action`, `expired`, `invalid_args` are terminal at once. `deferred` — back to the queue
  without spending an attempt; optional `retry_in` seconds before it is offered again.
- Acks are idempotent: acking a terminal command again with the same outcome is `ok`.

Response `data`: `{"results": [{"id": 18, "status": "done"}, {"id": 19, "status": "pending"}, {"id": 99, "status": "ignored"}]}`
— `status` is the command's state after the ack; `ignored` = unknown id, another server's id or stale claim token.

### 4.3 Legacy aliases

`GET /api/v1/connect/pull`, `POST /api/v1/connect/confirm`, `POST /api/v1/connect/fail` stay as thin wrappers over
the same queue (pull = claim without a heartbeat, confirm = ack `done`, fail = ack `failed`). New plugins use sync.

## 5. Action vocabulary (`kind: action`)

`player` is set for every action whose name starts with `player.`, `message.player`, `message.title`,
`group.*`, `economy.*`, `ban.*`, `comms.*`, `notify.player`.

| action | args | meaning |
|---|---|---|
| `player.kick` | `reason` | kick |
| `message.player` | `text` | chat message to the player |
| `message.broadcast` | `text` | chat message to everyone |
| `message.title` | `title`, `subtitle`?, `fade_in`?, `stay`?, `fade_out`? (ticks/seconds per game) | on-screen title (Panorama/HUD on CS2) |
| `notify.player` | `title`, `text`, `icon`? | rich notification (toast/Panorama); fall back to a chat message |
| `group.add` | `group`, `expires_at`? (ISO) | add permission/admin/VIP group (LuckPerms, admin plugin, VIP-Core…) |
| `group.remove` | `group` | remove it |
| `economy.deposit` | `amount`, `currency`? | in-game currency (Vault, Shop-Core…) |
| `economy.withdraw` | `amount`, `currency`? | |
| `ban.apply` | `reason`, `duration` (seconds, 0 = permanent), `admin`?, `ref`?, `record`? | |
| `ban.lift` | `admin`?, `ref`? | |
| `comms.gag` / `comms.mute` | `reason`, `duration`, `admin`?, `ref`?, `record`? | chat / voice block |
| `comms.unblock` | `type` = `gag`\|`mute`\|`all`, `admin`?, `ref`? | |
| `admin.reload` | — | reload admin cache (after a site-side change) |
| `vip.reload` | — | reload VIP cache |
| `menu.refresh` | — | drop cached menus (for `player` only when set) |

New actions are added by name; unknown names must be answered `failed: unsupported_action`, never crash.

`admin` (≤ 64 chars) is the name of the site moderator, for the admin system's "banned by" column and the message the
player sees; without it the plugin writes its own name. `ref` (≤ 64 chars) is the site's handle of the sanction: keep
it with the sanction and send it back in the event the action causes (§6.1). Both are optional and both may be
missing from a site that predates them.

`record` (optional, `ban.apply` / `comms.gag` / `comms.mute`) says who writes the sanction into the admin system's
own database. Absent — the plugin does, as before. `"site"` — the row is already there (the site wrote it itself):
apply the sanction to the player now (kick, mute, gag) and write **nothing** to that database, or it gets a second
row. Unknown values are treated as absent. A plugin that predates the argument ignores it and writes its row; the
site then recognises that row as a double of its own, so nothing breaks, but the database holds two rows.

### 5.1 Actions of one game

A plugin may execute actions that make sense in its game only. Their names start with the game (`rust.…`), the
plugin lists them in `capabilities.actions[]`, and a site module declares the same name before it sends one
(§10). The delivery rules of §4 apply unchanged.

| action | args | meaning |
|---|---|---|
| `minecraft.item.give` | `item` (namespaced id, `minecraft:` may be left out), `amount`? (≥ 1, default 1, at most 100 stacks), `components`? (`[…]` on 1.20.5+, `{…}` on 1.20.4), `name`? (≤ 64, `&` colour codes), `on_full`? = `defer`\|`drop`, `ref`? | give an item stack to an online, alive player |
| `gmod.ps.item.give` | `item` (Pointshop item id), `ref`? | give a Pointshop item; one the player owns is `done` |
| `gmod.ps2.item.give` | `item` (Pointshop 2 item class), `ref`? | give a Pointshop 2 item; a full inventory → `deferred: inventory_full` |
| `fivem.item.give` | `item`, `count`? (1–1000), `metadata`? (object) | an inventory item through the framework (ox_inventory, QBCore, ESX; VORP and RSG on RedM) |
| `fivem.vehicle.give` | `model`, `garage`?, `props`? (object) | a vehicle in the player's garage (Qbox) |
| `fivem.job.set` | `job`, `grade`? (≥ 0) | set the player's job and grade (Qbox, ESX, QBCore, ND Core; VORP and RSG on RedM) |
| `rust.item.give` | `item` (short name, `rifle.ak`), `amount`? (≥ 1, default 1), `skin`? (workshop id), `blueprint`? (bool: teach the blueprint instead of giving the item), `name`? (≤ 64), `on_full`? = `defer`\|`drop` (default `defer`), `ref`? | give an item to an online, alive, awake player |

`rust.item.give` is all or nothing — a repeated command must never double a half-given stack: unknown `item` →
`failed: invalid_args`; the player is offline or asleep → `deferred: player_offline`; dead or wounded →
`deferred: player_dead`; no room and `on_full: defer` → `deferred: inventory_full` (and a chat line asking to free
space); `on_full: drop` → what does not fit is dropped at the player's feet and the ack is `done`. A blueprint the
player already knows is `done`. Only empty slots count as room, and one action gives at most 100 stacks (more →
`invalid_args`), as does `blueprint: true` for an item that has no blueprint.

`minecraft.item.give` follows the same rules (`deferred: player_dead` with `retry_in: 30`, `inventory_full` with
`retry_in: 60`); whatever the inventory still refuses after the room check is dropped at the feet, never lost.

## 6. `POST /link/events`

```json
{"events": [
  {"type": "player.join", "id": "j-8f1c02", "at": "2026-09-23T12:00:00Z", "identity": {"type": "steam", "value": "76561198000000001"}, "name": "Player", "data": {}},
  {"type": "player.death", "id": "d-8f1c03", "at": 1790000000, "identity": {"type": "steam", "value": "76561198000000001"}, "name": "Victim",
   "data": {"attacker": {"type": "steam", "value": "76561198000000002"}, "attacker_name": "Killer", "weapon": "ak47", "headshot": true, "match_id": "c1f0…", "round": 14}},
  {"type": "round.end", "id": "r-8f1c04", "data": {"winner": "ct", "reason": "bomb_defused", "scores": {"ct": 9, "t": 5}, "match_id": "c1f0…", "round": 14, "map": "de_mirage"}},
  {"type": "vote", "at": 1790000000, "identity": {"type": "minecraft", "value": "…"}, "data": {"service": "example-list"}}
]}
```

Response `data`: `{"accepted": 3, "duplicates": 1, "rejected": [{"index": 4, "reason": "invalid_type"}]}`.

- **Batch:** ≤ 100 events per request. More → `400 bad_request` and nothing is taken: split the batch. Events are
  processed and announced on the site in the order of the array.
- **`id`** — optional string of 1–64 chars, unique per event on this server (a counter, a UUID). The site takes an
  `id` once per server within 24 hours: a repeat is counted in `duplicates` and announced to nobody, so a batch whose
  answer was lost is simply sent again. An event without `id` is never deduplicated. Send an `id` with everything
  that must not count twice (deaths, rounds, votes, reports).
- **`rejected`** — events the site refused, by index in the request: `malformed` (not an object), `invalid_type`
  (`type` missing or longer than 64), `invalid_id`, `data_too_large` (`data` over 16 KB of JSON). The rest of the
  batch is still taken; do not resend a rejected event unchanged.
- `identity` is the player the event is about (the victim of a death, the one who joined). An identity of a type the
  server's auth mode does not accept (§2.1) is dropped and the event is delivered without it.
- The server is always the one the token names: there is no server id in an event, and a request without a valid
  token (and signature, when required) is refused before anything is read.

Types are free strings; anything namespaced (`myplugin.event`) passes through untouched. The site dispatches each
one as the core event `flute.gamelink.event` (`GameLinkEventReceived`) — site modules decide what it means. For the
types below the payload is **canonical**: send exactly these keys. Older spellings are still accepted and rewritten
by the site (`EventNormalizer`), unknown keys inside `data` pass through.

| type | `data` | also accepted |
|---|---|---|
| `player.join` | `{}` | — |
| `player.quit` | `seconds`? (int, time on the server), `reason`? | `duration`, `session_seconds` → `seconds` |
| `player.death` | `attacker`? `{type, value}`, `attacker_name`?, `assister`? `{type, value}`, `weapon` (string, `""` if unknown), `headshot` (bool), `tags`? (list of words about this kill, §6.3), `hitgroup`? (where the fatal hit landed: `head`, `neck`, `chest`, `stomach`, `left_arm`, `right_arm`, `left_leg`, `right_leg`; anything else is dropped), `match_id`?, `round`? — the victim is the event's `identity` | `attacker` as a bare id (taken as the victim's identity type) or `type:value`; `killer` / `killer_name` |
| `player.stats` | `counters` `{<word>: int}` — what the event's `identity` did since the plugin last told (§6.3), `match_id`?, `round`? | — |
| `round.end` | `winner` (team key), `reason`?, `scores` `{<team key>: int}`, `match_id`?, `round`?, `map`? | — |
| `match.start` | `match_id`, `map`, `teams`? (as in `sync.match`) | — |
| `match.end` | `match_id`, `winner`?, `scores` | — |
| `wipe` | `at`? (when the world was reset, ISO 8601 or Unix seconds), `type`? (free word: `map`, `blueprints`, `full`), `map`?, `size`? (int), `seed`?, `blueprints`? (bool) — the server's world was reset (a new map, a new season) | type `wipes.done` → `wipe` |

`match_id` is the `id` of `sync.match` (§3). Strings are cut to 64 chars (team keys to 16), a value of the wrong type
is dropped, never an error.

`wipe` is an untrusted signal: the core does nothing with it, and a site module that plans wipes takes it only as
the confirmation of one it expected around that time.

`player.join` / `player.quit` also open and close the player's play session on the site ahead of the next sync, when
the event is fresh (`at` within 2 minutes) and the batch carries no more than 10 of them. They only make it prompt:
the player list of a full sync stays the source of truth and corrects a lost, late or repeated event, and time is
always counted by the site clock — `seconds` is diagnostic.

### 6.1 Sanctions issued on the server

A plugin reports a ban or a chat / voice block that somebody issued or lifted **on the server**: an admin in the
game or the admin system's console command. A sanction that simply ran out is not reported. The event's `identity` is the sanctioned player;
an `id` is required in practice (a sanction counted twice is a second punishment).

| type | `data` |
|---|---|
| `ban.issued` | `reason` (string, `""` if unknown), `duration` (seconds, 0 = permanent), `admin`? `{type, value}`, `admin_name`?, `source`?, `ref`? |
| `ban.lifted` | `admin`? `{type, value}`, `admin_name`?, `source`?, `ref`? |
| `comms.issued` | `type` = `gag`\|`mute`, then as `ban.issued` |
| `comms.lifted` | `type` = `gag`\|`mute`\|`all`, then as `ban.lifted` |

- `admin` is the identity of who did it; absent for the console and for the admin system itself. `admin_name` is
  what the server shows for them. Also accepted: `admin` as a bare id (taken as the player's identity type) or
  `type:value`; `minutes` instead of `duration`; `kind` instead of `type`.
- `source` — the admin system the sanction lives in (`simpleadmin`, `iksadmin`, `adminsystem`, `litebans`, …), ≤ 32.
- **Echo.** A sanction the plugin applied on a site action (§5) comes back from the admin system as the same event.
  The plugin remembers `(player, ban | gag | mute, issued | lifted)` for 30 seconds after it ran the action; an
  admin-system event that matches is sent **with the action's `ref`** when the action had one and is **not sent**
  when it had none. The site treats an event with a `ref` it knows as a confirmation, never as a new sanction.
- Send these only when the plugin really learns of the sanction (an admin system's event or API). A typed admin
  command is not one: it proves neither the right to ban nor that the ban happened.

### 6.2 A player reports a player — `chat.report`

Sent when a player files a report from the game (`!report`, a menu). The event's `identity` is the reporter, `name`
their nick; an `id` is required in practice (a report counted twice is a second voice against the player). The core
passes the event on as any other; a site module that keeps reports reads it, and without one it is ignored.

```json
{"type": "chat.report", "id": "rp-8f1c09", "at": 1790000000, "identity": {"type": "steam", "value": "76561198000000001"}, "name": "Reporter",
 "data": {"target": {"type": "steam", "value": "76561198000000002"}, "target_name": "Suspect", "reason": "wallhack", "message": "sees through smoke",
          "map": "de_mirage", "match_id": "c1f0…", "round": 14, "tick": 81234,
          "target_stats": {"kills": 31, "deaths": 4, "headshots": 27},
          "recent_chat": [{"at": "2026-09-23T12:00:00Z", "text": "ez", "team": false}]}}
```

| key of `data` | value |
|---|---|
| `target` | who is reported: `{type, value}` or `type:value`, of a type the server's auth mode accepts (§2.1). Missing or the reporter themself → the event is dropped |
| `target_name`? | the nick the server shows for the target, ≤ 64 |
| `reason` | what the reporter picked or typed, ≤ 200 (`""` if nothing) |
| `message`? | free text of the reporter, ≤ 500 |
| `map`?, `match_id`?, `round`?, `tick`? | where it happened; `match_id` is the `id` of `sync.match` (§3) |
| `target_stats`? | up to 8 integers by a lowercase key (`[a-z_]`, ≤ 24): the target's numbers in this match |
| `recent_chat`? | the last lines the target wrote, oldest first: `{at?, text, team?}`; only the tail is kept |

A value of the wrong type is dropped, a longer string is cut — never an error. The site decides what a report leads
to; the plugin gets no answer beyond the batch counters.

### 6.3 More than kills — `tags` of a death and `player.stats`

Both are optional: a plugin that sends neither is counted as before, and a site that knows neither ignores them.

- **`tags`** of `player.death` say how the attacker made this kill: `first_blood` (the first kill of the round),
  `no_scope`, `thru_smoke`, `wallbang`, `blind` (the attacker was flashed), `domination`, `revenge`. At most 8 words of
  `[a-z][a-z0-9_]{0,31}`; a site module counts the ones it knows for the attacker, under the same rules as the kill.
- **`player.stats`** carries what cannot be read from deaths, for one player (the event's `identity`):
  `{"type": "player.stats", "id": "s-c1f0-14-76561198000000001", "identity": {…}, "data": {"counters": {"shots": 41, "hits": 12, "damage": 356, "mvp": 1}}}`.
  - Counters are **deltas** since the previous `player.stats` of that player, never totals; one that did not move is
    left out. At most 32 words per event, each a positive integer below 10⁹.
  - Send it when a round ends, when the player leaves and before a map change, through the same queue as every
    event. The `id` is required: one span of one player gets one id, kept when the batch is sent again, so a batch
    sent twice adds once and two spans never share an id.
  - Nothing during warmup and nothing for bots, as with deaths.
  - **One source per figure:** what a death already says (kills, headshots, weapons, `tags`) is never repeated here.

Words the site counts today (a module may count more; an unknown word is dropped by whoever does not know it):
`shots`, `hits`, `damage`, `mvp`, `bombs_planted`, `bombs_defused`, `bombs_exploded`, `hostages`, `teamkills`,
`suicides`; survival games: `animals`, `npcs`, `sleepers`, `helis`, `apcs`, `barrels`, `built`, `crafted`, `gathered`.

## 7. Accounts

### 7.1 Linking — `POST /link/accounts/link`

The player gets an 8-character code on the site (profile → Settings → Linked accounts → «Получить код»,
valid 10 minutes, single use) and types `/link CODE` (Minecraft) or `!link CODE` (CS2) in game.

**Two steps.** The in-game command only *claims* the code. The site then shows the account owner both sides —
their site account and the game profile (nickname, first/last seen, deliveries on the server, lines from
`LinkMergePreviewContributor`s) — and the owner presses «Объединить» or «Это не я». Nothing is linked until then.
The claim lives 10 minutes from the moment it was made.

Request `{"identity": {"type": "steam", "value": "…"}, "name": "Player", "code": "K7Q2M9XP"}` (code is
case-insensitive). Response `data`:

```json
{"user_id": 5, "name": "Site name", "linked": false, "pending": true,
 "message": "Almost done! Confirm the link on the website: Profile → Settings → Linked accounts.",
 "expires_at": "2026-09-24T12:10:00+00:00", "profile_url": "https://…"}
```

- `pending: true` — claimed, waiting for the owner. Show `message` (already translated into the account's
  language) and do **not** treat the player as linked yet (no "linked" event, keep the cached menu).
- `linked: true, pending: false` — the identity was already on this account; the code is spent, nothing to confirm.
- Same identity + same code again → the same `200` (idempotent). Another identity with a claimed code →
  `link_code_invalid`.
- Errors: `link_code_invalid` (unknown / expired / used / rejected / claimed by someone else), `already_linked`
  (the identity belongs to another site account — the code owner is told on the site), `too_many_requests`
  (5 attempts per identity per minute).
- The answer reaches the game as a `message.player` command (§5) — «linked» or «declined» — queued for that
  identity on the server that sent the claim, only if the server reports `message.player` in
  `capabilities.actions`, and delivered only while the player is online. After a confirm the player card
  (§7.3) shows `linked: true`; plugins that cache it should refresh on that message or on the next join.

**Plugins written before the two-step flow** read `linked`/`name` and would say "Linked to <name>" on a
`pending` answer. Update them to: (1) branch on `pending` and show `message`; (2) fire their "player linked"
event only when `linked` is `true` (or when the player card later says so); (3) implement `message.player` so
the result reaches the player. FluteMCLink: `PlayerCommands` `case "link"` → `link.pending` message +
no `PlayerLinkedEvent` while `pending`.

### 7.2 One-time sign-in link — `POST /link/accounts/login-url`

Request `{"identity": {…}}` → `data`: `{"url": "https://site/link/login/…", "expires_at": "…"}`. Only on a server
where the admin switched on `link_allow_login` (off by default), only for an account that linked this identity itself
with a code (§7.1) — a Steam sign-in on the site alone is not enough — and never for an account holding an `admin` /
`admin.*` / `moderation.*` permission. The URL opens a confirm page ("Sign in as <name>?"); the button signs that
browser in once, within 2 minutes (accounts with 2FA still get the second-factor step). Issue and use are written to the
audit log. Show it as a clickable chat link / QR and show `message` of an error. Errors: `login_disabled`,
`not_linked`, `identity_unverified`.

### 7.3 Player card — `GET /link/players/{type}:{value}`

```json
{"identity": {"type": "steam", "value": "76561198000000001"}, "linked": true, "user_id": 5,
 "name": "Site name", "avatar": "https://…", "profile_url": "https://…",
 "roles": [{"id": 2, "name": "VIP", "color": "#f5a524", "priority": 10}],
 "balance": 120.5, "currency": "RUB", "banned": false}
```

Not linked → `linked: false`, `user_id: null`, no account fields. An unverified identity (§2.1) on a server that does
not vouch for it → `linked` as is, `user_id: null`, no account fields. `profile_url` is `null` when the
account hides its profile. Site modules may add keys
(`LINK_PROFILE_CONTRIBUTOR`), e.g. `"vip": {…}`.

### 7.4 Balance charge — `POST /link/balance/charge`

Requires the server's **Allow balance charge** switch and an `Idempotency-Key` header (unique per purchase, reuse
it on retries — a retry replays the first answer with `Idempotent-Replay: true` instead of charging twice; a refusal
(any 4xx) is not remembered, so the same key after a top-up charges).

Request `{"identity": {…}, "amount": 49.9, "reason": "Case: Dragon", "reference": "plugin-order-8812"}` →
`data`: `{"charged": 49.9, "balance": 70.6, "currency": "RUB"}`. Errors: `charge_disabled`, `not_linked`,
`insufficient_funds`, `purchases_blocked`, `identity_unverified`, `idempotency_conflict`, `bad_request`.
`charge_disabled` also comes from a site module's rule against balance payments on that game (a platform licence
that allows one payment provider only); the menu's `charge_and_deliver` refuses the same way.

## 8. In-game menu

The site keeps **one** declarative menu tree for every game; each plugin renders it with whatever menu system the
server has — a chest GUI, a numbered chat menu, a Panorama panel, NUI HTML. The plugin paginates by itself (there
is no server-side paging). Renderer differences are negotiated once, in the sync:

```json
"capabilities": {"menu": {
  "images": false,           "descriptions": false,  "html": false,  "qr": false,
  "colors": true,            "input": false,
  "max_items_per_page": 7,   "max_title_len": 32
}}
```

| key | meaning when `true` / set |
|---|---|
| `images` | can show `image` URLs (pages) |
| `descriptions` | can show a multi-line `description` under a page title |
| `html` | descriptions may contain HTML (Panorama / NUI); otherwise the site strips tags |
| `qr` | can draw a QR code for `open_url` results |
| `colors` | chat colour codes are fine in labels (the site sends none today; reserved) |
| `input` | can ask the player for free text (reserved for amount/nickname inputs) |
| `max_items_per_page` | the renderer's page size (AMXX/SourceMod 7, chest 45) — informational, the plugin pages |
| `max_title_len` | longest label the renderer shows; the site keeps `label_short` within `min(32, this)` |

### 8.1 `GET /link/menu?identity=type:value&locale=ru`

`data`: `{"enabled": true, "version": "b1946ac9e5f1", "root": {"id": "root", "type": "page", "label": "Menu", "label_short": "Menu", "items": […]}}`.
Fetch when the player opens the menu; cache per player until `menu_version` changes or a `menu.refresh` action
arrives. `locale` is the player's client language when known (`ru`, `en`, `pt-BR`), otherwise the site default;
optional `name` = the player's current nick.

Menu switched off by the admin (globally or for this server) → `{"enabled": false, "version": "…", "root": null}`
and `POST /link/menu/action` answers `404 feature_disabled`. The same flag arrives as `menu_enabled` in every
sync, so plugins can unregister the command without asking.

The admin customises the tree on the site (Admin → Servers → «Игровое меню»): order within a page, hide
(permanently or until a date), per-locale labels, for all servers or one. The plugin receives the result — nothing
to implement, only honour `menu_version`.

### 8.2 Items

Every item has:

| field | always | meaning |
|---|---|---|
| `id` | yes | stable string, unique in the tree, `^[a-z0-9][a-z0-9_.:-]{0,127}$` — the only thing a plugin ever posts back; admin overrides are keyed by it, so contributors never generate it randomly |
| `type` | yes | `page` \| `button` \| `info` \| `toggle` |
| `label` | yes | full text |
| `label_short` | yes | selectable items: ≤ 32 chars (or `max_title_len`), price already appended — **text-only renderers show only this**; `info`: same as `label` (wrap it, never cut) |
| `icon` | no | generic icon key: `user`, `coins`, `crown`, `star`, `gift`, `key`, `link`, `gear`, `shop`, `ban`, `clock`, `chart`, `info`, `warning` — map it to an item/emoji/glyph or ignore |
| `icon_game` | no | the contributor's override for this server's `platform.game` (e.g. `DIAMOND_SWORD` for Minecraft, an image URL for Rust) — prefer it over `icon` |

Per type:

| type | extra fields | render |
|---|---|---|
| `page` | `items`, `image`? (only if `images`), `description`? (only if `descriptions`; otherwise it arrives as the first `info` line) | submenu |
| `button` | `action` `{"type", "text"?, "mode"?}`, `price`? `{"amount", "currency"}`, `price_label`? (`"49.9 FC"`), `disabled`, `reason`? | selectable line; rich renderers show `label` + `price_label`, text renderers `label_short`; disabled → greyed / not selectable, show `reason` |
| `info` | — | non-selectable line |
| `toggle` | `value` (bool) | on/off line; selecting it posts `payload.value` = the new value |

`action.type` tells the plugin what to expect, but the plugin never executes an action itself — it always posts
§8.3: `command`, `link_action`, `charge_and_deliver`, `custom` (just post), `open_url` (the result carries the URL;
`mode` hints `qr` or `hint`), `confirm` (`text`: ask first, then post with `payload.confirmed = true`).

The site's own entries: `core.profile` (account, balance, sign-in link), `core.link` (how to link, only while not
linked), `core.settings` (the `!settings` page — open it directly by id; modules add toggles there). A page left
empty gets one `info` line, so renderers never face an empty page.

### 8.2.1 Renderer mapping (guidance)

| platform | menu system | what to use |
|---|---|---|
| Minecraft (Paper/Folia plugin, Fabric and NeoForge mods) | chest GUI framed with glass panes (`max_items_per_page` 28) | page/button → item; `icon_game` = material (`PLAYER_HEAD`, `DIAMOND`), else map `icon`; `label` as name, `price_label` + `description`/`reason` as lore; toggle = lime/grey dye |
| CS2 (CounterStrikeSharp, SwiftlyS2) | centre-screen list with a cursor (W/S, E, A, R), 5 rows visible (`max_items_per_page` 12); chat menu as the fallback (7); cs2-menus under Metamod | `label_short`; price, toggle state and reason in colour on the right of a row |
| CS:GO / CSS (SourceMod) | numbered menu (`max_items_per_page` 6 on CS:GO, 7 elsewhere) | `label_short` only; disabled → `ITEMDRAW_DISABLED`; `info` → `ITEMDRAW_DISABLED` line; paging by SourceMod |
| CS 1.6 (AMXX) | `menu_create` (7 per page) | as SourceMod, with `\y` / `\r` / `\d` colours and `\R` for what a row shows on the right; strip non-ASCII if the client font lacks it |
| Rust (Oxide/Carbon) | CUI | `images` + `descriptions`; `icon_game` may be an image URL |
| FiveM / RedM | NUI (HTML) | everything: `html`, `images`, `descriptions`, `qr` |
| GMod | Derma | `images`, `descriptions` |
| Hytale | native UI | declare what the API offers |

The admin's game menu screen draws each of these renderers (`Admin/Packages/Server/Support/GameMenuPreview.php`, skins `assets/js/game-menu-*.js`). A plugin that changes how its menu looks changes its skin in the same release.

### 8.3 `POST /link/menu/action`

Request `{"identity": {…}, "item_id": "example.buy.vip30", "payload": {"confirmed": true, "request_id": "c1f0…"}}`.
The site rebuilds the menu for this player, finds the item (a forged or stale id → `unknown_menu_item`, a disabled
one → `menu_item_disabled`), and runs it: queues commands for this server, charges the balance, and so on.

`payload` keys: `confirmed` (after a `confirm` answer), `value` (toggle), `request_id` — a fresh random id per
click, unique per player. The same `request_id` never charges twice: a repost within 10 minutes returns the
first result, a later one succeeds without charging or queuing the commands again, and a repost while the first is
still running gets 409 `idempotency_conflict`.
Always send it for buttons with a `price`.

`data`:

```json
{"result": "ok", "message": "Purchased!", "notify": {"title": "Store", "text": "VIP 30 days", "icon": "star"},
 "refresh": true, "open_url": null, "confirm": null}
```

- `result`: `ok` | `error` | `confirm` (ask the player `confirm.text`, then repost with `payload.confirmed=true`).
- `open_url`: `{"url": "…", "mode": "qr"|"hint"}` — show a QR or a clickable/copyable link.
- `refresh`: reload the menu. Delivery commands created by the action arrive in the next sync (next_sync drops to
  5 s), so a plugin may trigger an early sync after `ok`.

## 9. Plugin checklist

1. Config: site URL + token (MC `flutelink setup <url> <token>`, CS2 `css_flute_setup <url> <token>`, Rust
   `flute.setup <url> <token>`, GMod `flute_setup "<url>" <token>` (the srcds console reads `//` as a comment
   unless quoted), FiveM and SA-MP `flute_setup <url> <token>`, or the config file). Every request signed (§1.1), every answer verified (§1.2); the token itself is never sent.
2. Sync loop with `next_sync`; full player list at least every 5 min; acks inside the next sync or via ack.
   Events: an `id` on each, ≤ 100 per request, the canonical payloads of §6; a batch that got no answer is resent as is.
3. Execute commands on the main thread, honour `require_online`/`delay`/`expires_at`, dedupe ids for 24 h.
4. `/link CODE` / `!link CODE`, `/login` / `!login` (7.2), menu command (`/flute`, `!menu`) and `!settings`.
5. Report `capabilities` honestly; answer unknown actions `unsupported_action`.
6. Back off on `429`/`5xx` (respect `Retry-After`), never on `4xx` loops. A `503` with `X-Flute-Restarting: 1` ran
   nothing: repeat that request as is (§1.4).

## 10. Site side, for module authors

- Send an action: `app(GameActions::class)->send($server, 'group.add', ['group' => 'vip'], 'example',
  player: $identityRef)` (takes the `Server`, not its id; validates args and support, throws `GameActionUnavailable`,
  returns the `CommandDelivery`). With a token the action is queued for the plugin, without one see below.
- The queue underneath, when no check is wanted: `app(CommandDeliveryQueue::class)->enqueueCommand($serverId,
  'lp user {player} parent add vip', 'example', player: $identityRef, playerName: 'Notch')` or
  `->enqueueAction($serverId, 'group.add', ['group' => 'vip'], 'example', player: $identityRef, requireOnline: false,
  expiresAt: …)`.
- The adapter itself: `app(GameAdapterResolver::class)->forServer($server)` returns the link adapter for servers
  with a token (kick / grant group / execute become queued actions).
- A menu page from a module: `SurfaceRegistry->add(SurfaceKeys::LINK_MENU_CONTRIBUTOR, MyMenu::class)`, where
  `items()` returns e.g. `['id' => 'example.vip', 'type' => 'page', 'label' => 'VIP', 'icon' => 'crown',
  'icons' => ['minecraft' => 'GOLDEN_HELMET'], 'items' => [['id' => 'example.vip.30', 'type' => 'button',
  'label' => 'VIP 30 days', 'price' => ['amount' => 99], 'action' => ['type' => 'charge_and_deliver',
  'amount' => 99, 'actions' => [['action' => 'group.add', 'args' => ['group' => 'vip']]]]]]]`; `'parent' =>
  'core.settings'` nests a toggle into the settings page. Actions stay on the site; `custom` / toggles call the
  contributor's `handle()`. New identity types: `app(LinkIdentity::class)->register('example', $normalizer, games: ['examplegame'])` —
  `games` makes it the type the link adapter uses for servers of that `mod` when no game adapter names one.
  A rule against balance payments on some servers: `app(LinkWallet::class)->refuseOn(fn (Server $s): bool => …)`.
- Typed twins of plugin events, dispatched right after the raw one: `Players\Events\PlayerKilled::NAME`
  (`victim`, `attacker`, `assister` + their `*PlayerId` when the site knows the player), `MatchRoundEnded::NAME`.
  `GameLinkEventReceived` carries the canonical `data`, the event `id` and `playerId`. Current match:
  `LinkLiveState::match($serverId)`. Intake: `Api\GameLink\LinkEvents`.
- A module's own route called by a plugin: `middleware: ['link', 'throttle:bearer,60,60']` → the server is the request
  attribute `link_server`; or `app(LinkGuard::class)->server($request)`. A file the game fetches by URL (no headers):
  route `GET /api/v1/link/feeds/{feedKey}/…` + `LinkGuard::feed($request, 'mymodule.name')`, the key from
  `ServerConnectTokenService::feedKey($server, 'mymodule.name')` — read-only, dies with the token; keep it out of logs.
- A server **without** a token is reached through its game adapter, if the game has one: `GameActions::send()` runs
  `raw`, `player.kick`, `group.add` / `group.remove` at once (RCON / the game's own database) and stores the result
  in the same delivery row and `CommandDeliveryFinished` event. Everything else on such a server is refused
  (`no_link`) — it needs the plugin.
- Extension points (`SurfaceRegistry`): `SurfaceKeys::LINK_SYNC_CONTRIBUTOR` (`LinkSyncContributor`),
  `LINK_PROFILE_CONTRIBUTOR` (`LinkProfileContributor`), `LINK_MENU_CONTRIBUTOR` (`LinkMenuContributor`);
  event `GameLinkEventReceived::NAME`.
