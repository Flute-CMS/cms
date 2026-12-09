# AGENTS.md — Admin Resources (styling, Blade, client JS)

## 1. Scope

Covers `app/Core/Modules/Admin/Resources/**` (sass, views, assets/js, lang) and
`app/Core/Modules/Admin/UI/Resources/**` (admin-ui-tokens.css, shell views, `assets/*.js`).
PHP/Screen/runtime rules live elsewhere — do not restate them here.

## 2. Tokens

| Fact | Value |
|---|---|
| Primitive scales + semantic aliases | `UI/Resources/css/admin-ui-tokens.css` |
| Source-of-truth color values | `Resources/assets/sass/theme/_variables.scss` (`:root`) |
| Token scope | `:root, .flute-ui, [data-flute-ui]` (all three, on purpose) |
| Dark mode | `[data-theme="dark"]` on any of the three scopes; `@media (prefers-color-scheme: dark)` applies only when neither `light` nor `dark` is pinned |
| Accent skins | `.flute-ui[data-color-scheme="ember\|ruby\|amber\|sage\|ocean\|mauve"]` (each sets its own `--ui-color-accent-contrast`) |
| Surfaces | Tone + spacing, not lines. `--ui-tone-0` canvas · `-1` content (cards, tables, settings groups — **no border, no shadow, no glass**) · `-2` raised (hover, selected row) · `-3` floating. Controls and nested items are a translucent fill: `--ui-color-fill` (`-hover`). Hairline `--ui-line` (`-strong`) only where two same-tone surfaces meet (rows, a sticky bar over its body) |
| Elevation | Floating layers only: `--ui-elev-float` (menus, popovers, select drops, tooltips) · `--ui-elev-modal` (modals, sheets, palette). Aliases of `--ui-shadow-raised/-overlay`. `--ui-shadow-btn` = a segment thumb raised off its track. `--ui-shadow-card` = a hairline ring, legacy — do not reach for it on new in-flow surfaces |
| Menus | The "…" panel (`.flute-more__menu`) is a `popover="manual"`: it renders in the top layer and `admin-more-menu.js` places it with fixed coordinates (flip above, clamp to viewport), so no table/card/modal overflow can clip it. One primitive for every floating list: `--ui-menu-*` tokens (bg one tone above raised, float shadow, 12px radius, 4px padding, 30px items with 8px radius, neutral `--ui-menu-hl` highlight shared by pointer and keys, check for selected in its own right-hand column, red for destructive; panels cap at the viewport and labels wrap — a floating list never scrolls sideways) + shared rules in `ui/_menu.scss` (select options, "…" menu, `[data-dropdown]`, labels, separators, scroll fade). Shell site/account menus, datepicker and colour panels read the same tokens. Motion: scale `--pop-scale`→1 from the trigger-side corner, `--dur-2 --ease-out` in, `--dur-1` fade out; opened from the keyboard = `.is-instant` (no enter motion). Floating panels over modals sit at z 100020. Select option icons: `Select::optionsMeta([value => ['icon' => 'sl.linear.*']])` — the path is rendered to SVG server-side |
| Fields | Input, textarea, select, picker, search, date/colour/icon triggers: filled `--ui-color-fill`, no border and **no shadow** at rest; a textarea takes the control padding (`(--ui-control-h − --ui-control-lh) / 2` vertical, `--ui-control-px` horizontal) and line-height 1.55; hover `-fill-hover`; focus = `-fill-hover` + 1px `--ui-color-focus-ring` edge, never a halo/box-shadow; invalid = negative edge only |
| Dates and times | Never a native `type="date|time|datetime-local"` (system calendar, English AM/PM). Form fields: `Input::type('date'…)` / `DatePicker` → `field-date`; a bare control in a toolbar, popover or hand-written form: `@include('admin::ui.schema.partials.date-control', ['mode' => 'date|time|datetime', 'name', 'value', 'id', 'config', 'attrs'])` — the posted input keeps its `name`/`data-*` and the native value format (`Y-m-d`, `H:i`, `Y-m-d\TH:i` with `dateFormat` containing `T`); `config.maxDate` (`Y-m-d`) replaces `max`. A wrapping `<label>` gets `for` = `id` (the picker moves it to the visible field). The display is `Intl` (`26 сентября 2026`); Esc closes only the picker; `form.reset()` restores the rendered value. Test: `tests/js/admin-datepicker.test.cjs` A date with time starts from the next full hour, not the current minute; a field named as an end (`ends_at`, `until`, `expires_at`) from 23:59; `config.defaultTime` (`H:i`) says otherwise. |
| Stacked table rows | Below 640px of the main column a row is a card with its own actions line: the row "…" is always shown there (hover reveal only in the grid layout, `ui/_list.scss`) |
| Radii | 6 · 12 · 16: `--fui-radius-xs` controls/rows, `--fui-radius` cards/menus/modals, `--fui-radius-2xl` fullscreen sheets |
| User-picked colours | Role/tag pills from DB colours: `@include tint-pill(--your-var)` (`Template/Resources/sass/_mixins.scss`) — pins lightness per theme so any hue clears 4.5:1. Never print a raw DB colour as text |
| Focus | One token: `--ui-color-focus-ring` (= accent). `:focus-visible` → 2px outline in it, 2px offset (`--ui-focus-ring` for shadow-drawn rings); fields and select triggers show only the 1px edge. Every `:focus*` ring/edge reads the token — never a literal or a palette var (pinned by `tests/Unit/Core/Admin/UI/FocusTokenTest.php`). Accent `#FB691E` only for the primary action, focus, selection and progress |
| Motion | Press: `--press-scale` in `--dur-1` / ease-out, release `--dur-3` / in-out. The kit's one scale (`--motion-*`, `app/Core/UI/AGENTS.md` § 8) under the admin's names — `admin-ui-tokens.css` maps `--motion-*` onto these, so kit sheets in the admin follow them. Motion is lively, not quiet (owner, 2026-10): surfaces arrive and plates/thumbs switch on `--ease-pop` (spring, 1.2% overshoot). `--dur-1` 100 press/small exits · `-2` 160 hover, popover/tooltip enter, content/pane arrival · `-3` 200 modal, tab indicator, accordion · `-4` 280 sheets, AI panel · `-5` 400 rare. `--ease-out` (enters, default) · `--ease-exit` (exits, always shorter than the enter) · `--ease-in-out` (on-screen travel: tab thumb, shared-element morph) · `--ease-drawer` (sheets) · `--ease-pop` (`linear()`: menus, modals, entering content, nav plate, tab ink, switch thumb) · `--ease-spring` (`linear()`, 4% overshoot: confirmations, badge pops). Both springs are cubic-bezier by default and `linear()` under `@supports`. `--press-scale` .97, `--pop-scale` .96, `--stagger` 30ms, `--delay-busy` 300ms (busy veils/dims/skeletons). All zero under reduced motion (OS or `<html data-reduced-motion>`); JS reads `--dur-*` from `getComputedStyle` instead of checking media queries |
| Hairlines | `--border-subtle/-default/-strong` are translucent ink (light) / white (dark) at low alpha — dark default 0.07, never above 0.14 |
| Selected control | `--ui-color-control` + `--ui-shadow-btn` (segment thumb, settings rail). Never an accent fill for "you are here" — accent is the page's one primary action |
| Card radius | every top-level container (card, table, stats strip, settings group) uses `--fui-radius` |
| Control size | Every single-line control (input, select, picker, search, date/colour, button, segmented track) reads `--ui-control-h/-px/-font/-lh/-icon/-radius`: sm 28 · **md 36 (default)** · lg 44. Pick a size by re-pointing the set: `--small`/`--large` modifiers or `[data-control-size="sm\|lg"]` on a container (dense toolbar). Never a literal control height |
| Button label | A hand-written `.flute-ui-button` / `.flute-ui-link` with an icon wraps its text in `<span>`. Bare text next to the icon leaves the svg the only child element, the icon-only rule (`:has(> svg:only-child)`) applies and the button collapses to a square |
| Tabs | Two looks, by what the tab does. Hub tabs that switch pages (`page-tabs`) are an underline strip that stands above the page header (`PageController` lifts it there: headers of sibling pages differ in height and moved the strip). Tabs inside a page (`.flute-tabs`, `.flute-list-tabs`) are flat plates: muted labels, the active one on the `--ui-color-control` plate the side rails use, counts as small chips. No hairline under either. A strip wider than its column scrolls on one line (never wraps): the hidden edge fades (`data-overflow`) and a mouse wheel scrolls it (`admin-tables-strips.js`). `list-tabs` and `page-tabs` also show a chevron at that edge on a hover device (`partials/strip-step`): their tabs sit in `.flute-list-tabs__scroll`, which is the scroll box, so the chevrons stay outside the fade; a hand-written `.flute-list-tabs` nav without that row scrolls itself. The main pane keeps `scrollbar-gutter: stable`, so a short tab next to a long one does not move the page sideways. The compact segmented control is the kit button group, for small mode switches only |
| Dependent settings | `.flute-when` children sit indented under their parent in the same card, no rail; `admin-tables-reactive.js` animates the reveal (height + opacity, `--dur-3` in / `--dur-2` out) |
| Font | Geist for body and headings (`--font`, `--font-header` in `base/_typography.scss`) |

- Never hardcode color/space/radius. ❌ `border-radius: 12px;` ✅ `border-radius: var(--fui-radius);`
- **No fallback literals on admin tokens** — every `--ui-*` / `--fui-*` is declared in
  `admin-ui-tokens.css`, so a fallback only hides a typo and forks the palette.
  ❌ `var(--fui-accent, var(--ui-color-accent, #d97757))` ✅ `var(--fui-accent)`
- Fallbacks are allowed only for JS-set vars (`--swatch-color`, `--flute-grid-columns`).
- **Declare an alias in the scope of what it points at.** A custom property resolves its
  `var()` on the declaring element; an alias on `:root` pointing at a `.flute-ui`-scoped token
  is silently invalid. Portalled nodes (popover, select drop, datepicker, tooltip, row overlay)
  live on `<body>`, outside `.flute-ui` — shell-only scoping breaks them.
- Components use the semantic trio (`--ui-color-positive/caution/negative`, `--fui-*`), never
  the numbered ramps; ramps are for tinted scales (log severity chips).
- Motion comes from the tokens above, never a literal duration or curve (`--fui-ease` is a legacy alias of `--ease-out`).
  Only `transform`/`opacity` move (accordions: `::details-content` block-size); never `transition: all`.
  Hover changes colour only; press is `scale(var(--press-scale))` on buttons. Popovers scale from the trigger
  (`transform-origin`), modals stay centred, exits are faster than enters. Keyboard-driven surfaces (⌘K palette,
  context menus) open instantly and only fade out. The global layer — reduced motion, page view transitions,
  pane arrival, disclosures — lives in `utils/_animations.scss`.
- A surface gets a `border` **or** a ring token, never both — a border plus a ring reads as a
  double outline. Borders pair with a drop-only shadow (`--ui-shadow-lg`), not `-raised`.
- Content swaps never show a blank or double-exposed frame. What did not change does not move; the old
  content drops at once when the new is ready and the new one plays `flute-content-in` (opacity .6 → 1,
  6px rise, `--dur-3 --ease-pop`), its blocks and the first 12 table rows `--stagger` apart (`utils/_animations.scss`; tab panes the same on `.is-entering`). Never fade content from 0, never cross-fade two pages (the old "flicker":
  old page to 0 in 100 ms while the new rose from 0 — the background showed through and the unchanged
  title and tabs ghosted and jumped on every tab click). Stat numbers roll (`[data-odometer]`, kit `odometer.js`: from 0 when first seen, from the old value after a swap); alerts and segmented controls have no entry animation; on first paint only the Flute-key banner shader, the shell aura, the update-center hero shader (only while an engine update is on
  offer or running), a chart's first draw and the stat odometers move.
- Shell aura (`.flute-shell__aura` in `<main>`, `shell-aura.js`, styles in `shell/_main.scss`): one Paper
  shader (preset `mesh`: the grainy mesh gradient of the site hero) behind the top
  460px under an angled mask; `--aura-*` are hue shifts of the accent, pastel in light; the bar is clear at rest. Only ambient background — do not add a second one, and never put it inside `#screen-container`.
- Any other Paper shader goes through `window.FluteShader.mount(el, {preset|frag+uniforms, vars, speed,
  pixels})` → `{repaint, destroy}` (kit `app/Core/UI/Resources/assets/fx/shader.js`, loaded by `ui::partials.fx-scripts`): lazy lib load after first paint, only on screen, ≤30 fps,
  paused hidden/offscreen, one still frame under reduced motion / save-data, nothing without WebGL2 (keep a
  CSS background under it), `.is-live` on the host when the canvas is up. Never a second render loop.
  Onboarding media (announcement modal, home "Getting started" cards, sidebar update card) is a
  `.flute-onb-bg[data-onb-shader="<preset>"]` layer under a real screenshot, mounted by `shell-onboarding.js`
  (extra calm presets `meshGradient`, `swirl`, `neuroNoise`, `waves` over the `--onb-*` colours in
  `shell/_onboarding.scss`); a different preset per slide, crossfading between slides.
- A node that keeps its id across a swap gets the old node's `class` and `style` back while htmx settles: what a
  script sets on it right after the swap goes in an attribute (`hidden`, `data-*`), not in an inline style (the
  rich text editor hides its textarea with `hidden`).
- Page changes: htmx swaps of `#screen-container` are plain swaps — never a View Transition (a document
  transition freezes rendering until htmx settles, so the whole admin froze mid-glide and jumped;
  `htmx:beforeTransition` is cancelled for every swap in `shell-product-chrome.js`). The page header and
  hub tab strip swap in place; the body gets `#screen-container.is-arriving` (`flute-content-in`). Full
  navigations use cross-document `@view-transition`: root, nav (`flute-nav`), top bar and page header swap
  in place, only the body plays `flute-content-in`. Toasts never start a document transition (kit
  `toast.js` moves cards with transform/opacity only).
- Active indicators glide as one solid shape, `--dur-5 --ease-pop`, transform-only WAAPI (FLIP from the
  stored previous box), and are never part of a View Transition (a snapshot morph carried the label along and
  only started once the server answered). `shell-product-glide.js`: the sidebar plate (one
  `.flute-shell__nav-plate` per pane, `nav[data-plate]` turns the row's own fill off; pinned copies keep
  theirs) leaves on click and re-parks on every `.is-active` change and pane resize; the link tab indicator
  (`.flute-list-tabs__ink` inside the active tab: the hub underline, the list plate) moves to the clicked tab
  on click and the same element is carried into the new strip after the swap. `admin-tables-tabs.js`: in-page tabs and the settings rail move
  `.flute-tabs__ink` the same way (no CSS transform transition — it would run twice); the hover plate drops
  instantly when its tab becomes active, so two shapes never overlap. Nav rows and tabs have no press
  scale; the shown pane gets `.is-entering` only on a user switch, never on load or when the remembered tab
  is restored. A tab switch fades its body in place (`flute-content-fade`: no rise, no row cascade), in-page and hub alike (`#screen-container[data-arrive="tab"]`, set by `shell-product-chrome.js`, which also dims the old body with `[data-leaving]` after `--delay-busy` while a slow tab loads); the rise of `flute-content-in` is for arriving on another screen. `--dur-3` is 0 under reduced motion, so everything lands instantly.
- Busy states wait `--delay-busy` (300 ms): block veils + spinners (`partials/_busy.scss`), the dim of a
  reloading `[data-flute-component]`, the surface skeleton. A fast request shows nothing.
- First paint is server-decided: `<html data-theme>` from the `theme` cookie, the rail from
  `nav-collapsed`, the top-bar trail from `UI/Shell/ShellCrumbs` (nav item › record heading or page
  title). Do not fill these from JS — the only client parts are the active in-page tab appended as the
  last crumb (the hash is invisible to the server) and the swap of the `<template data-shell-crumbs-next>`
  that `ui/page.blade.php` ships with every htmx page.
- New token → add it to `admin-ui-tokens.css` in the shared scope (value referencing
  `theme/_variables.scss`), then use the alias. Never invent a one-off literal in a component.

## 3. Hard bans (`app/Core/UI/AGENTS.md` §2, verbatim — non-negotiable)

| Ban | Reason |
|---|---|
| "No one-sided border or stripe." | Left/top accent lines, inset shadow stripes, `::before` bars on a container. Carry state on a dot, chip, bare glyph or background. Hairline dividers between same-tone surfaces are fine. |
| "No tinted icon tiles; no per-row glyph buttons that take a column." | No coloured box with an icon on the left of a card/row/alert/list item/wizard choice, no icon+title+description decoration cards: title leads, at most a plain 16px glyph in the text colour, real logos/game art allowed. `RowAction::askAi()` renders inside the row "…" menu (`<x-admin::more-menu :quiet="true">`). |
| "No `text-transform: uppercase` with `letter-spacing`." | Shouting labels; recede via size/weight/colour. |
| "No monospace for prose or data cells." | Mono is only for copyable code; use sans + `font-variant-numeric: tabular-nums`. |
| "No inline styles for anything themeable." | Colour/spacing/radius must come from token vars. |
| "No fallback literals on admin tokens." | A fallback hides a typo and forks the palette. |
| "Declare aliases in the scope of what they point at." | Wrong scope once flattened every legacy `border-radius` to 0. |

Icons: `<x-icon path="sl.linear.*" />` in admin; Flute AI is always `flute.ai`. ❌ inline `<svg>` in a view.

## 4. SCSS

- Four entry files, compiled and loaded in this exact order (`views/ui/shell-chrome.blade.php`,
  registered in `app/Core/Template/TemplateAssets.php`):
  `admin.scss` → `admin-ui.scss` → `admin-shell.scss` → `admin-modules.scss`.
  The split exists so an edit rebuilds ~250 KB instead of ~520 KB. Keep the order; cascade depends on it.
- Partial map: `base/` reset+typography · `layouts/` screen, error · `partials/` tooltip,
  skeleton, busy, popover, confirmation, md-content · `components/` legacy widgets ·
  `ui/` schema kit (entry `ui/_index.scss`) · `shell/` chrome · `utils/` animations.
- Add a partial → `@import` it in the matching entry. No `@extend` may cross a part boundary.
- Naming: BEM with SCSS nesting — `.flute-savebar { &__strip { … } }`; state = `.is-active`
  (or a real `[data-*]` the JS sets), never a styling-only utility class.
- Nesting depth ≤ 3 levels below the block. Deeper → new block.
- `!important` only against third-party widget CSS (`_pickr`, `_editor`). Never in
  first-party component styles — fix specificity instead.
- Component styles live with the component; utilities are only generated for `admin.scss`
  (`'utilities' => true` in `TemplateAssets.php`) — do not add hand-written utility classes.
- Delete styles when the markup goes. Dead selectors are not kept "just in case".
- Rebuild: `php flute cache:clear` (clears asset caches). ❌ `php flute template:cache:clear`
  does NOT recompile SCSS/JS.

## 5. Blade

| Directory | Put here |
|---|---|
| `views/ui/schema/` | Schema-kit renderers driven by admin Layout/Screen objects — **look here first** |
| `views/components/` | `<x-*>` reusable components (props/slots, no page context) |
| `views/partials/` | Include-only fragments bound to a specific layout/field |
| `views/layouts/` | Page frames (screen, sortable) |
| `views/pages/`, `views/actions/`, `views/players/` | Concrete screens |

- Cap: view ≤ 300 lines; > 500 must be split into partials. `ui/schema/ai-workspace.blade.php`
  (572) and `ui/schema/table.blade.php` (359) are existing violations — split, don't grow them.
- Component when it takes props/slots and is reused; partial when it only unpacks one layout's data.
- Props: declare with `@props([...])` and default in the declaration; pass `:attr` for expressions.
- Escaping: `{{ }}` by default. `{!! !!}` only for HTML the server itself built
  (`$column->buildTd()`, `$command`, `$action`) — never for a user- or DB-supplied string.
  Empty states: `$textNotFound` / `$subNotFound` are plain strings from
  `ConfiguresEmptyState` (`Table::empty()` or `def.no_results_found` / `def.import_or_create`)
  and print through `{{ }}` in `partials/layouts/table.blade.php` and `layouts/sortable.blade.php`.
  `$buttonNotFound` is an `Action` whose `__toString()` builds the markup — that one stays `{!! !!}`.
  Keep it that way: `admin.empty.no_results_for` carries `:query`, so any empty text that grows a
  search-query placeholder is user input.
- i18n: `__('admin.key')` in Blade; `{!! __($description) !!}` is the one legit unescaped `__()`
  (descriptions carry links) — everything else uses `{{ __(...) }}`.
  Translation values hold text, not markup: `i18n/ru/admin.php` `performance_info` takes a
  `:documentation` placeholder with the label in `performance_info_link`, so the caller builds the
  anchor (the key currently has no consumer in the repo; other locales still bake the `<a>` in).
- `i18n/ru/def.php` keeps legacy **four**-form plurals (`"minutes" => "минут|минута|минуты|минут"`).
  `trans_choice()` reads the first form for 1 and the last for everything else, so these resolve to
  the genitive plural. Rewriting them to three forms is a separate decision — do not fold it into
  an unrelated change.
- Adjacent-directive gotcha: never write `@endif@if(...)` glued together — Blade miscompiles.
  Put a newline between them, or move the branch into `@php`.

## 6. Reuse before creating

1. `app/Core/UI/AGENTS.md` §10 (alias index) + `views/ui/schema/` — does the kit already render it?
2. `views/components/` and `views/partials/` — is there a near-match?
3. Can it be an extra prop / variant on the existing component? Do that.
4. Only then create — and register its SCSS in the right entry.

Two-column pages use the `split` schema type (`ui/_split.scss`, documented in `../AGENTS.md` §4) — never a per-page
`grid-template-columns` block keyed on a `data-flute-component` id (`emails.scss` `email-editor` of the e-mail layout page — the template editor already moved to `split` —/
`notification-template-editor` are older ones to fold into it).

Page layouts break on the page column, not the viewport: `@container shell-main (…)` (`.flute-shell__main`),
so the open AI dock narrows a page the way a small window does. Converting a viewport width: above 860px
subtract the 240px nav (1080→840, 991→760, 900→660), below it the number stays. Keep a viewport `@media`
only for what can render outside the shell (overlays). The shell itself folds the nav to the rail while the
column is under 720px (`shell-product-nav.js`: the cookie is not written; a manual toggle wins until the dock
next opens or closes), the top bar goes icon-only under 760px, and a squeezed trail folds its ancestors into a
"…" menu. The settings rail folds behind a section picker under 900px (`_settings.scss`, `admin-tables-tabs.js`).

Row details open in the row surface via `Table::rowSurface()` (centred modal), not a new page, unless
the record needs a shareable URL. Empty space under a short list is fine — no filler blocks.

### Grouped rows (parent / child)

`Table::groupBy()` API, collapse cookie, header actions, drag: `../UI/AGENTS.md` §4. Rule kept here: groups are header rows in the same list — no separate "groups" screen.

### Choosing entities: `Fields\Picker` — never a `Select` for roles, permissions, users…

API and sources: `../UI/AGENTS.md` §3.

## 7. Client JS

- **No build step.** Plain ES served as-is via `@at('…/file.js')`; no imports of npm packages,
  no bundler, no JSX/TS syntax. Vendor libs are committed pre-minified
  (`UI/Resources/assets/third-party/marked.min.js`, `purify.min.js`).
- Start every file with `// @ts-check` and declare externals: `/* global translate, u */`.
  Shared types live in `types/flute-globals.d.ts` (`window.Flute`, `htmx`, …) — extend that file
  instead of casting to `any`.
- Chunking: keep one concern per file and split at feature boundaries
  (`js/richtext/*.js`, `js/input/*.js`, `UI/Resources/assets/shell-ai-*.js`). Do not append new
  features to an existing `admin-tables-*.js` chunk unless it owns that feature — add a sibling
  file and enqueue it. Those chunks share helpers via `window.__fluteAdminTables`; only
  `admin-tables-boot.js` (loaded last) wires listeners, in a fixed order, and sets `FluteAdminTables`.
- Translations: `translate()` may be undefined (no i18n bundle on some shells).
  ❌ `translate('def.search')` ✅ `typeof translate === 'function' ? translate(key) : fallback`.
  Its return can contain HTML — never inject it via `innerHTML` without sanitizing.
- Server→client effects go through `window.FluteUI` (`flute:*` HX-Trigger, surfaces, toasts).
  Admin-only dispatch (`data-flute-action`, `data-flute-surface`) belongs in `admin-tables-actions.js` / `admin-tables-surface.js`.
- `window.FluteAdminUI` owns exactly one thing: `dirty` (`js/admin-ui/dirty-guard.js`).
  Never re-add a generic admin runtime (eventbus/toasts/surfaces) — the old one was dead code.
- Never put page- or package-specific logic in the shared runtime; put it in that package's
  `Packages/<Name>/Resources/assets/js/`.

### Flute AI block kit

Moved to the `AGENTS.md` of the private module implementing the AI contract ("Client: Flute AI block kit"; the kit is the core's base interface: shown on `ai()->assistant()` = `admin.ai`, locked with the subscription offer while `ai()->available()` is false). Reuse it, never fork it.

### Charts

Moved to `../UI/AGENTS.md` §2. Rule kept here: one SVG chart kit, no ApexCharts, no chart libraries.

## 8. Traps

- Table styles are scoped to `.flute-ui-page`. A table rendered outside it (modal, drawer) is wrapped in a scope of its own by `enhance()` (`admin-tables-core.js`) — a surface returns the table as is, no hand-written `<div class="flute-ui-page">`.
- Paging/sorting pushes history entries marked `fluteBoost`; the entry being left is marked on the first push, so "back" to the first page reloads the rows (`admin-tables-list.js`). Do not `pushState` an unmarked entry over a table.
- Inline row actions (`->inline()`) wrap inside the row card at ≤ 640px (`.flute-table__actions`, `_list.scss`); keep them to short labels.
- A chart mounted before the chunk of its type has run is drawn again when the type defines itself (`charts-core.js` `waiting`); `FluteCharts.render()` may be called at any time after `charts-core.js`.
- SCSS/JS edit not showing → `php flute cache:clear`, not `template:cache:clear`.
- Alias declared in the wrong scope silently resolves to nothing — this is what flattened every
  legacy `border-radius` to 0. Keep aliases in `:root, .flute-ui, [data-flute-ui]`.
- Portalled UI (popover, select drop, datepicker, tooltip, row overlay) renders outside `.flute-ui`; tokens it needs must exist on `:root`.
- The interface scale is a CSS `zoom` on `.flute-shell` (`data-ui-scale`: compact 0.92, large 1.08). A rect (`getBoundingClientRect`) is measured after the zoom, a style written inside the shell is applied before it: divide a position or size taken from rects by the zoom measured on the spot (`Flute.zoomIn(host)`, a 100px probe in that parent). Check a JS-positioned element at compact and large: at normal the mistake does not show.
- Drag sorting (`js/sortable.js`, `[data-sortable]`): a tree drags by `.reorder-handle`; a flat list adds `data-sortable-row` and the whole row drags (links and buttons inside included, a touch after a short hold), a row with `.non-draggable` stays put. Lists are bound on load, after an htmx settle and after `flute:admin.component.reloaded`.
- `@endif@if(...)` on one line breaks Blade compilation.
- `$sections` is reserved by a global view composer — never name a view variable `sections`.
- Reordering the four SCSS entries changes the cascade; a "harmless" swap breaks overrides.
- New `--fui-*` used before it is declared in `admin-ui-tokens.css` yields transparent/0 —
  it fails silently, not loudly.
