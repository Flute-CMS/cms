# Standalone (out-of-CI) Playwright e2e

Live-stack browser checks that need a real server, so they are intentionally
kept out of the CI pipeline:

- `ui-kit.spec.mjs` — full gate for the UI-kit catalog at `/_dev/ui-kit`
  (rendered probes, console/network errors, keyboard and state contracts,
  overlays, theming, an HTMX boost swap).
- `kit-audit.mjs` — visual/style sweep of every component page, reporting
  machine-detectable defects (overflow, unresolved icons, empty stages).

## Requirements

- A running Flute stack (dev docker compose: `flute-app` on `http://localhost:8080`).
- Node + npm on the host.

## Run

```bash
cd tests/e2e-sections
npm install
npx playwright install chromium   # first time only; fast if the browser is cached
npx playwright test               # ui-kit gate
node kit-audit.mjs                # style sweep
```

## Environment variables

| Variable    | Default                 | Meaning                     |
|-------------|-------------------------|-----------------------------|
| `FLUTE_URL` | `http://localhost:8080` | Base URL of the live stack. |
| `BASE`      | `http://localhost:8080` | Same, for `kit-audit.mjs`.  |

The stand generates absolute `localhost:8080` URLs, so same-origin HTMX boost
swaps require that exact origin — `127.0.0.1:8080` is the same server but a
different origin and would break boost XHRs.

## Notes

- Console shows pre-existing prefetch `404`s (`/pricing`, `/meet`) and a guest
  `/api/translate` `403` — known stand noise, filtered by exact URL so every
  other console/network error still fails the run.
