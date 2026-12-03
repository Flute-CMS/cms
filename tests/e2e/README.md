# tests/e2e — Standalone (out-of-CI) Playwright e2e for the whole Flute frontend

Real-browser tests that click through the live app: the public site (main
template, modals, theme), the admin panel, and the installer guard. Sibling of
`tests/e2e-sections` (UI-kit e2e); same pattern, broader scope.

## The suite raises its own environment

`npm test` does everything on its own:

1. `scripts/ensure.mjs` — installs missing Node deps (`npm install`) and
   Composer deps (`composer install`) on a fresh checkout.
2. `global-setup.mjs` — applies pending DB migrations (`php flute migrate`),
   starts the dev server when none is running (`php flute serve`, waits for
   `/health`; `E2E_FRESH_SERVER=1` forces a restart of a stale one), clears
   caches (`php flute cache:clear`), ensures the temp admin `e2e_admin`
   (`ensure-admin.php`) and seeds the admin session via the wire API
   (storageState — specs then click the UI for real).
3. `global-teardown.mjs` — DB safety-net cleanup (`run-cleanup.php`) and stops
   the server only when the suite started it (an external stack is left alone).

No manual steps beyond Node + PHP + a reachable MySQL for the dev database.

## Run

```bash
cd tests/e2e
npm install          # once (or let npm test handle it)
npx playwright install chromium   # first time only
npm test             # = node scripts/ensure.mjs && playwright test
```

## Structure

```
specs/
  site/            main-template.spec.mjs (homepage chrome, theme switch,
                   mobile tabbar), modals.spec.mjs (open, close btn, ESC,
                   overlay click), topup.spec.mjs (top-up window -> invoice
                   row with amount/currency/rate -> /payment/{tx} redirect to
                   the provider; stops there: no core gateway has a sandbox)
  installer/       installer.spec.mjs (guard: wizard never served when
                   installed; full wizard opt-in via E2E_INSTALLER_FULL=1)
  auth/            login.spec.mjs (success and wrong password via the real
                   modal, one attempt each — login is rate-limited),
                   register.spec.mjs (sign-up modal -> account row + session,
                   or unverified + no session under e-mail confirmation),
                   password-reset.spec.mjs (turns auth.reset_password on and
                   back; form -> token row; link minted by the reset service
                   since mail is not captured -> new password in, old out),
                   two-factor.spec.mjs (enable in settings, sign out, wrong
                   code refused, Node-computed TOTP accepted)
  admin/           00-navigation.spec.mjs (every core page),
                   05-crud-sweep.spec.mjs (8 CRUD flows: pages, socials,
                   oauth-clients, webhooks, server-groups, structure nav item,
                   avatar-frames incl. real image upload, promo codes —
                   create -> verify -> delete), 10-notifications,
                   crud-{api-keys,currencies,redirects,roles}
helpers/           reusable modules: index (re-exports), base (BASE/rid/shot/
                   goto), auth (popups, modal login, wire login), site (modals,
                   theme, mobile menu, template chrome), admin (surfaces, forms,
                   dialogs), server (environment lifecycle), fixtures (php
                   fixtures, sql, isSignedIn, wireAccepted, modalLogin for any
                   account), totp (RFC 6238)
global-setup.mjs / global-teardown.mjs / scripts/ensure.mjs
ensure-admin.php / run-cleanup.php (also drops e2e_u_* accounts and their
invoices) / fixtures.php (user, reset-token, config, sql — needs DB_* env)
```

## Environment variables

| Variable            | Default                 | Meaning |
|---------------------|-------------------------|---------|
| `FLUTE_URL`         | `http://localhost:8088` | Base URL of the live stack; same host as the site's `app.url`, or forms post to the other host without the session cookie |
| `E2E_FRESH_SERVER`  | unset                   | `1` = kill whatever listens on the `FLUTE_URL` port and start a fresh dev server there |
| `E2E_INSTALLER_FULL`| unset                   | `1` = run the destructive full installer wizard (needs an uninstalled stack; setup then skips migrate, the temp admin and the login) — with `--grep "full wizard"` |

The dev config hard-sets the asset base to `http://localhost:8088`, so browse
through that exact origin (`127.0.0.1:8088` is a different origin and breaks
asset/JS).

## Scope: core pages in the browser, module tests live in the modules

Per `tests/AGENTS.md`, module tests belong to the module:
`app/Modules/*/Tests/Admin/` (PHPUnit, picked up by the `admin-screen` suite).
This Playwright suite covers only pages registered by `app/Core/Modules/Admin`
(`00-navigation.spec.mjs` asserts the PageInventory core set).

## Bugs the sweep found

- **Promo codes could not be created via the admin UI (fixed).**
  `PromoSaver::save()` called `syncRoles()` before assigning the entity fields:
  the first `save()` on an unpersisted entity is a Cycle no-op, and the second
  `save()` then becomes an UPDATE (id=0) instead of an INSERT — the UI showed a
  success toast and closed the drawer, but no row was ever written. Fixed by
  assigning fields + saving first, then syncing roles. Verified end-to-end by
  the `promo-codes` sweep case (create -> verify -> delete).

## Known issues on this branch

- Modal login success is flaky on dev (CSRF rotation between the intersect
  form fetch and the wire POST) — the test is `test.fixme`'d with the reason;
  the wrong-password path is exercised for real.
- `/admin/demos` returns 500 (Demos module Cycle ORM bug, git-ignored module).
- Module admin pages (bans, punishments, leaderboards, …) can
  intermittently 404: module admin route registration is flaky per worker on
  this branch (route table can go stale between requests).
- The dev server degrades after ~15 min of heavy admin requests (FrankenPHP
  workers accumulate state); the suite orders the heavy admin walk first and
  retries slow pages. `E2E_FRESH_SERVER=1` restores a clean state.

## Nothing here is mocked

The suite runs against the real application: real MySQL (the dev `flute`
database), real controllers/ORM/Blade/SCSS/JS, real browser clicks. There are
no hand-written stubs in the repo either: static analysis (PHPStan) reads the
real vendor code.
