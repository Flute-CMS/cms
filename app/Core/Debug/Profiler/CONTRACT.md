# Flute Profiler — collector contract

Symfony-Web-Profiler-parity system. This file is the **single source of truth** a
collector author needs: implement against it and you never have to read another
collector's source. Everything lives under `app/Core/Debug/Profiler/`, namespace
`Flute\Core\Debug\Profiler`.

The page UI is the dev indicator (§6) plus `/_profiler`. It is **dev-only**: nothing renders or
collects unless `is_debug()` is true.

---

## 1. What a collector is

One collector = one `/_profiler` panel. It gathers a slice of per-request
data once (after the response is ready), then exposes it to the `/_profiler`
page. To add one you create **exactly two new files** and append one
line to the registry — you touch no existing collector.

```
Collector/<Name>Collector.php        (PHP class, this contract)
View/panels/<name>.blade.php          (Blade panel partial)
collectors.php                        (append your FQCN — the ONLY shared edit)
```

---

## 2. Interface — `Contracts/DataCollectorInterface.php`

```php
interface DataCollectorInterface
{
    public function collect(Request $request, Response $response): void;
    public function getName(): string;              // machine name, [a-z0-9_-], unique
    public function getData(): array;               // serialisable array<string,mixed>
    public function getIcon(): string;              // inline 24x24 SVG for the sidebar
    public function getToolbarSegment(): ?string;   // short value next to the sidebar entry, or null
    public function getTemplate(): string;          // panel partial name, e.g. "profiler::panels.request"
}
```

`Request` / `Response` are `Symfony\Component\HttpFoundation\{Request,Response}`.

### Contract rules
- **`collect()` runs once, after the response.** It MUST be fail-safe (never throw
  into the kernel — the Profiler already wraps each call in try/catch, but do not
  rely on that for cleanup). Populate data via `setData()` / `set()`.
- **`getData()` must be plain and serialisable** — arrays + scalars only, **no
  objects, closures, or resources**. It is `serialize()`d to disk by
  `FileProfilerStorage` and re-hydrated verbatim for historical requests. If you
  store an object it will not round-trip.
- **`getName()`** is the machine name. It keys: the profile data map, the sidebar
  menu `<li class="{name}">`,
  and (by convention) the panel filename. Keep it lowercase, unique, stable.
- **`getToolbarSegment()`** returns the short string shown next to the icon (e.g.
  `"48 ms"`, `"12"`) in the `/_profiler` sidebar. Return `null` to show none
  (e.g. the exception block hides itself when there were no exceptions). Return
  `""` to show the icon with no value.
- **`getTemplate()`** — do NOT implement this yourself. The base class returns
  `profiler::panels.{getName()}` automatically. Override only if your panel file
  name deliberately differs from your machine name (avoid this).

---

## 3. Base class — `Contracts/AbstractDataCollector.php`

**Extend this, not the raw interface.** It holds the `$data` array and gives you
typed accessors so the panel partial stays terse.

```php
final class FooCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $this->setData([ 'count' => 3, 'items' => [...] ]);   // whole array, or:
        // $this->set('count', 3);
    }
    public function getName(): string { return 'foo'; }
    public function getIcon(): string { return '<svg ...>...</svg>'; }
    public function getToolbarSegment(): ?string { return (string) $this->getInt('count'); }
}
```

### Provided by the base class (do not re-implement)
| Member | Purpose |
|---|---|
| `getData(): array` | returns `$this->data` |
| `getTemplate(): string` | returns `profiler::panels.{getName()}` |
| `getToolbarSegment(): ?string` | default `null` (override to show a segment) |
| `hydrate(array $data): void` | Profiler loads stored data before rendering history — do not call it yourself |
| `getStatus(): string` | `"normal"` \| `"warning"` \| `"error"` — tints the sidebar entry; default `"normal"` |
| `setData(array): void` | replace the whole data array (protected) |
| `set(key, value): void` | set one key (protected) |
| `get(key, default=null): mixed` | read one key (protected) |
| `getInt / getFloat(key, default): …` | typed reads (protected) |
| `getArray(key, default=[]): array` | typed array read (protected) |

`getStatus()` colours the sidebar entry: `warning` → amber, `error` → red,
`normal` → default grey (`fp-nav__item--{status}` in `page.blade.php`).

---

## 4. Registration — `collectors.php`

The **ordered** array of collector FQCNs, top→bottom
in the sidebar. This is the **only shared file** you edit. Add a `use` import and
one array entry at the position you want:

```php
use Flute\Core\Debug\Profiler\Collector\FooCollector;
return [
    RequestCollector::class,
    TimeCollector::class,
    // ...
    FooCollector::class,      // <-- append here
];
```

`Profiler` instantiates each class with `new $class()` (no constructor args — keep
your constructor argument-less), skips any that are missing or don't implement the
interface, and runs them in array order.

---

## 5. Panel partial — `View/panels/<name>.blade.php`

Registered under the Blade namespace **`profiler::`** (the controller calls
`template()->addNamespace('profiler', __DIR__.'/Profiler/View')`). Your panel is
`@include`d by `page.blade.php` with two variables:

```blade
@php /** @var array<string,mixed> $data */ @endphp   {{-- your getData() output --}}
@php /** @var \Flute\Core\Debug\Profiler\Contracts\DataCollectorInterface $collector */ @endphp
<h2>Foo</h2>
...
```

Read from `$data` only (it is the stored/hydrated array, so panels render live and
historical requests identically). `$collector` is available if you need
`getStatus()` etc., but prefer `$data`.

### Panel CSS vocabulary (vendored Symfony `profiler.css`, use these classes)
- `<h2>` panel title; `<h3>` sub-section titles.
- KPI block:
  ```html
  <div class="metrics">
    <div class="metric-group">
      <div class="metric"><span class="value">3 <span class="unit">ms</span></span><span class="label">Time</span></div>
    </div>
  </div>
  ```
- Key/value tables: reuse the shared partial instead of hand-rolling —
  `@include('profiler::panels._table', ['title' => 'Headers', 'rows' => $data['headers'] ?? [], 'empty' => 'None'])`.
  It renders an `<h3>` + a two-column table, or an empty state when `rows` is empty.
- Raw `<table><thead><tr><th>…</th></tr></thead><tbody>…</tbody></table>` is styled.
- Empty state: `<div class="empty"><p>Nothing collected.</p></div>`.
- Status pills: `class="status-success | status-warning | status-error"`.
- `class="font-normal"` on `<span>` for non-bold monospace values.

Keep the panel `<= 300` lines (view cap). Escape untrusted values (Blade `{{ }}`
auto-escapes; only use `{!! !!}` for your own trusted SVG/markup).

---

## 6. Icon, brand, and the dev indicator

### Icon conventions (`getIcon()`)
- Return a **single inline `<svg>`**, `width="24" height="24" viewBox="0 0 24 24"`.
- Use `fill="currentColor"` (or `stroke="currentColor"`) so the sidebar's grey /
  status colours apply. No external refs, no `<style>`, no scripts.
- Copy Symfony's `Resources/…/Icon/{name}.svg` for exact parity where one exists.

The **brand logo is Flute's, never Symfony's**: `DebugProfilerController::fluteLogoPair()`
inlines `public/assets/img/logo.svg` and `logo-light.svg` into the `/_profiler`
header (CSS shows the one matching `[data-theme]`). Do not reintroduce a Symfony logo.

### Dev indicator (`DevIndicator` + `View/devbar/`)
Collectors do **not** feed the page UI directly. `ProfileSummary::of(Profile)`
condenses a profile into a human route `label` (`Controller@method`, else the
matched pattern, else the path; generated `route_…` names are dropped), overview
numbers, stages, queries grouped by shape (`nPlusOne` at ≥ `N_PLUS_ONE` repeats,
`slow` at ≥ `SLOW_QUERY_MS`) and a flat issue list (PHP errors, warning+ logs,
N+1/slow queries, 4xx/5xx). With `$withSource` (the summary endpoint only) issues
also get a code frame and call stack from `SourceFrame`, which reads **only**
`app/**.php` and ignore-lists vendor, `[internal]` and `app/Core/Router/*` frames.
Change what the indicator shows there, not in a collector.

- **Corner dock**: a `<flute-devbar>` host on `<html>` (outside `<body>`, so body
  swaps keep it) with a shadow root — page CSS never reaches it. The `flute.logo`
  mark with a status dot + server time opens the menu; with issues, a red/amber
  "N проблем ×" pill sits next to it and opens the issue overlay (× hides it until
  the count changes). Drag the mark to any corner (`localStorage["flute-devbar-corner"]`);
  `Alt+Shift+D` toggles the menu. Page CSS may lift it with `--flute-devbar-lift`
  on `:root`; target the host as `#flute-devbar`.
- **Menu**: route, status, time; items open compact views — Performance (metric
  chips rated good / needs improvement / poor: server time, TTFB, LCP, INP, CLS
  from `PerformanceObserver`, SQL, memory; stage waterfall; recent requests),
  Database queries (table: query, calls, total with a proportion bar, N+1), Background
  requests; then live reload switch, full profile, hide for the session.
- **Issue overlay**: centred card, pager over the page's issues plus those of its
  failed background requests; title, file:line, code frame, call stack, copy.
- Data: `GET /_profiler/{token}/summary` (same gate as `/_profiler`), fetched lazily.
- Copy lives in `i18n/<locale>/devbar.php` (ru + en); `DevIndicator` ships the
  current locale's strings in the boot record and the client pluralises with
  `Intl.PluralRules` (`issues_one|few|many|other`).
- **Live reload** has no UI of its own: `DevLiveReload` emits `flute:hr` events
  (shown in the mark) and exposes `window.__fluteHr.setPaused()` (the menu switch).
- Client: classic `// @ts-check` scripts in `View/devbar/*.js`, concatenated in
  `DevIndicator::SCRIPTS` order; styles in `devbar.css` + `overlay.css` + `motion.css`.
- Motion lives in `motion.css` only: one easing set (`--ease-out`, `--ease-in`,
  `--ease-spring`) and three durations (150/200/250 ms), transform/opacity keyframes.
  JS just restarts a class (`NS.replay`), counts numbers up (`NS.countUp`) and springs
  the dock into its corner (FLIP). Charts animate once per opened view, never on live
  updates. `prefers-reduced-motion` switches every animation and count-up off.

---

## 7. htmx / Wire / dynamic requests — already handled, do not re-add

Baked into the foundation:
- **`Profiler::record($request, $response)`** stamps **`X-Debug-Token`**,
  **`X-Debug-Token-Link: /_profiler/{token}`** and **`X-Debug-Time` /
  `X-Debug-Issues` / `X-Debug-Level`** on **every** dev response — full page,
  htmx fragment, Wire fragment/action (`POST /wire`), and JSON. So every
  sub-request is stored, inspectable, and charted without a round trip.
- `View/devbar/capture.js` patches `fetch` (Wire, JSON) + `XMLHttpRequest`
  (htmx, axios) once per window, records every response that carries a token as
  a background request of the page, and treats a boosted htmx GET or the live
  reload refetch as a new page. The tab's last 30 requests live in
  `sessionStorage["flute-devbar-history"]` for the sparkline.

A new collector needs to do **nothing** for htmx/Wire — just collect its data. The
Profiler runs identically for fragment/JSON requests; only the indicator *markup* is
injected into full-page `text/html` responses (fragments get the headers only).

---

## 8. Storage & rendering flow (reference)

1. Kernel (Integration phase) calls `Profiler::record($req, $res)` once per request.
2. `Profiler::collect()` runs every registered collector, builds a `Profile`
   (`token`, method, url, status, time, ip, `collectors` data map).
3. `FileProfilerStorage::write()` serialises it to
   `storage/logs/profiler/{token}.prof` and appends a summary line to
   `index.csv` (`token,method,url,status,time,ip`) for history search. Rolling
   window of 100 profiles.
4. Indicator: `DevIndicator::render(ProfileSummary::of($profile))` before `</body>`.
5. `/_profiler` (+ `/_profiler/{token}`) on `DebugProfilerController` reads a stored
   `Profile`, re-hydrates the collectors (`collectorsFromProfile()`), and renders
   `profiler::page` (sidebar of panels + header + history search).

---

## 9. Hard rules (every collector)
- Dev-only: assume `is_debug()` is already true when `collect()` runs; never render
  in prod. Do not add your own gating side effects.
- `php -l` must pass in the container:
  `docker exec flute-app php -l /var/www/html/app/Core/Debug/Profiler/Collector/<Name>Collector.php`
- File caps: collector `<= 400` lines, panel `<= 300`.
- Argument-less constructor. No new Composer deps. Reuse existing Flute data
  sources (services, `*Timing*`, `*Registrar*`, `RuntimeMetrics`, etc.) — do not
  re-collect what the engine already tracks.
- Additive only: never edit another collector or `App.php`.
