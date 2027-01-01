# AGENTS.md — Template engine, themes, public assets (`app/Core/Template`)

## 1. Scope

- Blade outside Laravel: `Blade.php` builds `illuminate/view` on `FluteBladeApplication` (the view provider takes its engines from `Container::getInstance()`, so the constructor sets it); the engine around it is `Template.php` + `Concerns/TemplateCore/*`.
- View resolution and theme fallback — `ThemeFallbackResolver.php`, `CachingViewFinder.php`, `app/Core/Theme/*`.
- Public-side assets: SCSS/JS/image resolution, runtime scssphp compilation, bundling, dev live reload (`Concerns/AssetResolution.php`, `ScssCompilation.php`, `AssetBundling.php`, `DevLiveReload.php`).
- **Inherited by `app/Themes/*`** (git-ignored, ships no AGENTS.md). Theme authors: this file is the contract.
- Not here: PHP style/comments → `app/AGENTS.md`. Kit component authoring + hard UI bans →
  `app/Core/UI/AGENTS.md` §2 and §10. Admin SCSS/Blade → `app/Core/Modules/Admin/Resources/AGENTS.md`.

## 2. View resolution

Order for every `view('flute::…')` / `template()->render()`:

| # | Step | Code |
|---|---|---|
| 1 | theme.json `replacements` → `module_replacements` (regex) → `wildcard_replacements` (fnmatch) rewrite the view path | `HandlesThemeCache::searchReplacementForInterface` |
| 2 | `BeforeRenderEvent` may rewrite view (`setView`) + data — top-level renders only | `HandlesTemplateRendering` |
| 3 | `flute::` namespace hints, in theme-hierarchy order | `HandlesComponents::setupThemeNamespaces` |
| 4 | hierarchy = module overrides (`template()->overrideViews($dir)`, prepended) → current theme → `extends`/`parent` chain → always `standard` last | `Template::overrideViews`, `ThemeFallbackResolver::getThemeHierarchy` |
| 5 | resolved name→file map persisted in cache (positive **and** negative) | `CachingViewFinder` |
| 6 | a **module** namespace (`shop::…`): the hierarchy's `views/modules/<namespace>/` directories are prepended, child first, then the module's own views | `HandlesComponents::moduleViewOverrides` |

- First theme in the hierarchy that has the file wins. A theme overrides a core view by placing the
  **same relative path** under its own `views/`. Nothing else is needed.
- `<x-alias>` components are auto-discovered from `views/components/**.blade.php`; alias = dotted
  relative path (`header/actions.blade.php` → `header.actions`). First theme in the hierarchy wins; cached 1h under `flute.template.components.<theme>`. Admin requests skip discovery entirely.
- A `<x-*>` tag compiles to the view its alias names at that moment, and the admin (`AdminPanel::loadComponents`, its own `button`, `card`, `fields.*`… plus admin-only ones) changes the table per request. So `Template\TemplateCompiler` names a compiled file after the view's path **and** a hash of the component table (aliases, class namespaces, anonymous paths and namespaces), and the engine forgets which views it compiled when the hash changes: a public view first compiled inside an admin request never hands the admin's components to the site. A worker restores the boot's table before every request (`RequestScope::reset`). Never write into `template()->getBlade()->compiler()` from a request for one purpose: compile with a `clone` (`ThemeCheck::views`). The admin calls `rememberPublicTable()` / `rememberAdminTable()` around its components (in a core `bootRequest()`, before module hooks); `publicTable()` is the first plus whatever changed after the second, and `ThemeCheck` compiles with it. A request rendering a draft theme (`ThemePreview::replacesActive()`) compiles into `<compiled>/previews/`, which `CacheMaintenance::run()` empties of files older than a day; the engine compiles again a file removed before its include.
- A theme overrides a module's view the same way, one level down: `app/Themes/<key>/views/modules/<namespace>/<same
  relative path>` (`views/modules/shop/index.blade.php` for `shop::index`, `…/shop/components/card.blade.php` for
  `<x-shop::card>`). It covers top-level renders, `@include` and `<x-ns::…>`, whichever of theme and module registers
  first. Not overridable this way: `flute` (its own chain above), `sections`, `admin*`, `studio*`.
  An override is a page of the public site: on an `/admin` path (by path, not by right) none is registered, so an
  admin screen rendering the same view name keeps the module's own. The decision is per request —
  `Template::syncModuleOverrides()` (`HandlesComponents::overrideModuleViews`) swaps the finder hints only when it
  flips, and `Runtime\RequestScope::reset` calls it for every request a resident worker serves.
  Pinned by `tests/Unit/Core/Template/ModuleViewOverrideTest`, `tests/Integration/Core/ThemeMarkupSeamsTest`
  (three requests in one process).
- Missing view anywhere in the chain → `InvalidArgumentException`; missing/invalid `theme.json` → logged and the whole theme falls back to `standard` (`ThemeManager::fallbackToDefaultTheme`).
- Caps: view ≤ 300 lines, > 500 must be split. Component when it takes props/slots and is reused;
  partial when it only unpacks one layout's data.

## 3. Writing a theme

Directory contract (`app/Themes/<key>/`):

| Path | Contents |
|---|---|
| `theme.json` | manifest — **required**, else the theme never installs |
| `views/layouts/` | page frames (`app`, `error`, `oauth`, `header`, `footer`) |
| `views/pages/` | concrete routes (`home`, `login`, `profile/*`) |
| `views/components/` | auto-registered `<x-*>` |
| `views/partials/` | include-only fragments |
| `views/widgets/`, `views/emails/` | widget bodies, mail templates |
| `views/modules/<namespace>/` | overrides of a module's views, same relative path (§2) |
| `assets/sass/app.scss` | the master SCSS entry (see §5): what every page needs; page/feature partials go to `scoped_styles` |
| `assets/scripts/`, `assets/images/` | plain ES (no build step), images |
| `presets/skin/*.json`, `presets/blocks/` | Studio skin / block presets; read along `extends`, child wins by key. A theme with its own look re-declares `flute.neutral` in `presets/skin/neutral.json`: that preset is the base the Style tab edits over and «Сбросить всё к теме» returns to |
| `lang/<locale>.json` | the theme's interface texts, flat `{"key": "text"}` (strings only, ≤ 64 KB, lint-checked), shown with `__('theme.key')`; read along `extends` (child wins) for the theme the request renders, Studio preview included; a locale without a file falls back like core keys (English). Never a locale switch in a view, script or `:lang()` rule (`Theme\ThemeTranslations`, read into the in-memory catalogue only) |

Manifest fields (all optional except `name`; unknown keys are ignored):

| Key | Effect |
|---|---|
| `name`, `version`, `author`, `description` | admin listing |
| `extends` \| `parent` | parent theme; chain is walked, cycles broken, `standard` always appended |
| `api_version` | theme-API target; > core (`ThemeManager::THEME_API_VERSION`) only logs a warning |
| `replacements` / `module_replacements` / `wildcard_replacements` | remap view paths (exact / regex / fnmatch) |
| `asset_replacements` / `asset_module_replacements` / `asset_wildcard_replacements` | same for asset expressions |
| `asset_scss_append` | `{"main": ["Themes/x/assets/sass/extra.scss"]}` — extra SCSS per context (`main`/`admin`), compiled into the theme's `app.scss` (and split parts with `appends: true`) only, never into a page's own `@at` sheet, which loads after it — a nested `:is(tag, &__x)` there is global. A module's `loadScss` is not an append: `ScopedStyles` sends it only where a view of that module rendered (full page: one bundle in place of `ScopedStyles::MARKER` right after the master — a layout without the marker gets none; htmx answer: `X-Flute-Styles`, loaded by `scoped-styles.js` before the swap), so it comes after the theme's appends |
| `scoped_styles` | `{"name": {"views": ["flute::pages.x", …], "scss": ["Themes/<t>/assets/sass/pages/_x.scss", …]}}` — a page's or feature's SCSS sent only where one of the listed views renders (`ScopedStyles::registerViews`, scope `theme:<name>`): one bundled sheet after the master on a full page, loaded before the swap on htmx (and on a fetch sending `X-Flute-Styles`, `staff-peek.js`). Compiled alone: no helpers, so no `@extend` of a helper or a master class (keep that extend in a master partial, as `.tiptap-editor .ProseMirror` in `_md-content`). Markup that sits on every page (a modal's frame and skeleton, a header button) keeps its rules in the master. Read along `extends`, parent first; a child redeclares a name to change it. Rules here load after a child theme's `app.scss`: override them with more specificity or redeclare the scope |
| `settings`, `layout_arguments` | theme settings schema; vars shared into every render |
| `scheme` | `"dark"` \| `"light"`: the only colour scheme the theme paints (read along `extends`, `ThemeManager::scheme()`, `theme_scheme()`). The page opens in it whatever the visitor's cookie (`color_scheme()`), `<html>` gets `data-scheme-fixed`, the scheme switchers are hidden, Studio's canvas stays in it and a colour edit in the Style tab writes both schemes |
| `frame` | `{key: {type, options?, default, label?}}` — Studio frame settings; types `toggle\|choice\|media\|link\|color-token` only; choice options are scalars or `{value, label, icon?}` (`icon` is an icon path; the Style tab draws the choice as tiles when every option has one); labels are text or `{locale: text}`; `when: {otherKey: value}` shows the setting only while every named setting has that value (a sidebar option under the side layout). Read with `frame('key')` (published, draft in Studio, else default). Validated by `Studio\Frame\FrameSchema`; a bad entry is dropped. The site brand is core: `site_brand()` |
| `zones` | `{"owner.name": label}` — section zones the theme renders with `section_zone('owner.name')`; registered for the active theme only |
| `check_paths` | `["/shop", …]` — more pages `ThemeCheck` renders before activation: local paths only (no host, query or `..`), at most 12 |

- ✅ Override a core view by copying it into your theme and editing it. ✅ Override a module's view under
  `views/modules/<namespace>/` (`replacements` only rewrites top-level renders, never `@include` or `<x-ns::…>`). ❌ Never edit files under `app/Core/**` or another theme to style yours.
- Stay compatible when core adds a view: **extend `standard`** and override only what you changed.
  A theme that copies the whole `views/` tree silently freezes every future core view.

### 3a. Child themes, preview, check

- A different look = a new theme that `extends: standard`, never more theme parameters. Scaffold:
  `Theme\Authoring\ThemeScaffold` (theme.json + `assets/sass/app.scss` =
  `@import 'Themes/standard/assets/sass/app';` then its own `theme/_tokens.scss`, `theme/_overrides.scss`).
  Importing the parent bundle by path keeps every future core style; never copy the standard import list.
- Style-tab tokens (every `SkinSchema` one) go in `:root[data-theme]`, no `!important`, valued as `presets/skin/neutral.json`: they beat standard by bundle order and lose to the later skin sheet; the rest derives from them (`var()`, `color-mix()`, `oklch(from …)`), `--font`/`--font-header` read `--font-body`/`--font-display`; a shadow the elevation control must not replace goes in `html:root[data-theme]`.
  `ThemeScaffold::tokens` still writes `html:root` + `!important` (beats the inline site colours): such tokens are fixed for the Style tab. Sections read the page colour: `.fs[data-fs-block]` resets
  FluteSelect's `.fs` text colour (`Sections/Resources/assets/axes.css`).
- Block system (Studio blocks): `axes.css` loads first and owns every block token — `--fs-rhythm` (gap between two
  plain sections; a section pads half each side, a painted band the full step), `--fs-width`, `--fs-title`,
  `--fs-hero-title`, `--fs-card-bg/-hover`, `--fs-muted`, `--fs-btn-bg/-fg`, `--fs-grid-gap`, `--fs-card-pad`,
  `--fs-radius`, `--fs-font-display` (= skin `font.display`). Skin `density` / `type.scale` scale them through
  `@container style(--density: …)`. A block nested in a container gets no page padding/column/rhythm
  (`.fs .fs[data-fs-block]`). An accent band re-points the tokens so cards/buttons read on it. Themes restyle
  blocks by setting these tokens, not by overriding block classes. Headers go through
  `Sections/Resources/views/partials/head.blade.php` (eyebrow, title, subtitle); the gallery drafts
  «Blocks gallery · content|layout|ui» (unpublished) + `tmp/blocks-gallery/{seed.php,shots.mjs}` are the visual check.
- Fonts come from the site, never another host (the visitor's address leaves before any consent). A theme names them in theme.json `fonts`, one entry per face: `{"family": "Inter", "weight": "400 800", "style": "normal", "unicode-range": "U+0000-00FF", "files": ["inter-400-latin.woff2"]}` with the file in the theme's `assets/fonts/`, or `{"family": "Geist"}` without files for a family the site already has (bundled `public/assets/fonts/<slug>/` or uploaded). `Studio\Fonts\ThemeFonts::link()` (in the same three layouts, before `theme-head`) copies the hierarchy's files to `public/assets/fonts/themes/<theme>/` beside a `fonts.css` of their `@font-face` rules whenever a manifest or a file is newer, so the theme's SCSS names the family directly; `FontRegistry::themeFamilies()` lists them for Studio too. The AI tools get those files through `ThemeScaffold::files()` / `fonts()` → `ThemeFontDownload`: Google Fonts fetched once by the server while authoring (woff2, subsets latin/latin-ext/cyrillic/cyrillic-ext, weights 400–800, size and time capped, files only from fonts.gstatic.com); a family it cannot fetch fails the call with the site's own families listed, never a remote link.
- Other extra `<head>` tags: `views/partials/theme-head.blade.php` — standard's `app`, `error`, `oauth` layouts `@includeIf` it. A CSS `@import url()` inside the bundle is invalid (not first in the file).
- Wrap instead of copy: `@include('Themes.standard.views.<path>')` renders the parent's file from an override of the
  same name (view names are relative to `app/`).
- `Theme\Authoring\ThemeCheck::run($key, render)`: manifest → `ThemeLint` (no `<?php`; `@php` only as plain assignments `@php $name = <expression>; @endphp`, the PHP the view compiles to is allowlisted (see the next point): functions only from `ThemeLintFunctions::HELPERS` and the pure `mb_`/`str_`/`array_` families, `app()` only as `app()->getLang()`/`getVersion()`, `config('key')` never written, static calls only the `ThemeLintFunctions::STATIC_CALLS` class+method pairs (`SectionText::of`, `SeoHead::*`, `Str::*`…; `@use` compiles to an import and is refused: an alias would be read against the lists under the name the view chose), method calls only the read-only names of `ThemeLintMethods` (`DIRECT` for a call right on a helper's result or on `$attributes`/`$errors`/`$slot` — `$errors` skips the callable check only there, `VALUE` plus the names modules registered for variables and deeper in a chain; a helper without a list has none), a callable argument of a function or method only an inline closure (`ThemeLintMethods::CALLABLE_ARGUMENT`: a string literal only where a Collection reads it as a key); only a plain name may be called — a string (interpolated or heredoc too), variable, array or bracketed expression before `(` is refused, as are `new`, `FILTER_CALLBACK`, `$app`/`$this`/`$__*`/`$GLOBALS`, variable variables, assigning `$errors`/`$attributes`/`$component` (Blade calls methods on them), `@props`/`@aware` naming such a variable and `<x-dynamic-component>` (it compiles a template from its name while the page renders); `include`/`require`/`eval`/`exit`/backticks are refused without brackets and also for `callLists: false`; any theme file that is not a view is refused with a PHP open tag (`<?` in text other than `<?xml`, `<?php`/`<?=` in images and fonts) — the standard theme is core code and still calls services a generated theme may not (`ThemeLintCallsTest` pins that list); a caller that holds view PHP to its own stricter list passes `issuesOf(..., callLists: false)`; no raw `{!! !!}` of request data, scripts same-origin only, no `<link href>`, stylesheet `url()` or `@import` to another host (fonts go in theme.json `fonts`; lint runs in `ThemeCheck` — `theme_check`, Studio's theme preview and activation — and the AI markup tools, never at render, and the admin Themes page activates without it: an installed theme with an old remote link keeps rendering), `<script>` only with `@nonce`, no `on*=`/`hx-on`, no non-Blade PHP, no fetch/cookie/eval in JS)
- Why the lint judges compiled PHP: four review rounds each got code past a lint that read the Blade source and modelled what Blade would make of it (`bind:x`, interpolated callees, `@class("…")` in a component tag whose double quotes Blade turns into single ones and pastes into PHP). `ThemeLintCompiler` compiles the view with a copy of the engine's compiler (its directives, component aliases and precompilers; unknown components as anonymous ones; nothing written or run) and `ThemeLintCalls` judges the tokens of that output. What Blade itself writes (`$__env->…`, `$component->…`, `Arr::toCssClasses`, the `app('…TemplateAssets')` of `@at`…) passes only in the shapes `ThemeLintCompiler` lists, anchored on a variable or qualified name the view did not write. Provenance is proven, not modelled: the source is compiled again with a marker after every `$` and `\` (after the name for `$attributes`: the tag compiler turns `{{ $attributes… }}` in a component tag into a bound attribute only under that name), and both outputs must match token for token once it is dropped — otherwise every token counts as the view's own and Blade's are refused with it. A process without the app (unit tests, scripts) has bare Blade, where the app's own directives stay text; `ThemeLintEngineTest` covers them on the booted engine. Blade writes a new shape (a directive, a Blade update): add it to `ThemeLintCompiler`'s lists anchored the same way, never by a plain function name the view can write too.
- Read methods of a module's view objects: `ThemeLintMethods::register('percent', 'isClosed', …)` from the module's `boot()`, by exact method name. The lint sees names, not types, so a registered name passes on every variable and chain of every view — a helper's result held in a variable (`@php $s = user(); @endphp {{ $s->x() }}`) included — though not on a call written directly on a helper's result or on `$attributes`/`$errors`/`$slot`. `register()` throws for a name in `ThemeLintMethods::UNREGISTRABLE` (on some core object it writes, queries — `query`, `select`, `find`, `findAll`/`findOne`/`findByPK`, `fetchOne`/`fetchAll`, `getRepository`, `transact` —, connects — `connect`, `apply` —, reaches the container — `get`, `make` —, or calls what it is given: `pipe`, `tap`, `when`, `reduce`, `where*`, `macro`…), in `CALLABLE_ARGUMENT` (`map`, `each`, `filter`… stay under their own rule), for any public method of an object an allowed helper returns (`ThemeLintHelpers` reads each helper's declared return type or `@return`: `UserService`, `UrlSupport`, `Parser`, `ActiveRouter`, `App`…; `carbon`/`collect`, whose list is `VALUE`, hand out plain values) that the helper's `DIRECT` list does not already allow (`user()->find()` held in a variable reaches any account), — that one only with the site's `app.debug` or development mode on (not `is_debug()`, which every CLI process has): otherwise the name is skipped and logged once (`templates` channel), so a method the core adds later never stops a module's boot, cron and queue included; and for anything not an identifier (`__call`). A registered name goes through the same callable-argument check as `VALUE`; it takes no callable on any object a view can hold, which is what makes it registrable, and `ThemeLintRegisteredMethodsTest` derives that set from ActiveRecord, `Select` and `Collection` and fails when a new one is neither refused nor ruled. Register only a method that reads under that name everywhere it is defined (a policy check named `deleteMessage` next to a service method that deletes stays unregistered); a view that needs a write or a query builder is not made to pass.
  → SCSS compiled in memory → every view compiled (a clone of the engine's compiler holding the components a public page of that theme gets: the boot's table without any theme's, the theme's hierarchy over the kit; never the admin's) + `token_get_all(TOKEN_PARSE)` → `/`, `/privacy`, a 404 rendered through the server's own HTTP, then every theme.json `check_paths` entry: those may answer 200, 302, 401 or 403 (a login wall is not a theme error), and an `X-Flute-Theme-Error` fails any of them. Each error names its file; a lint finding or a render error its line, a compile error the Blade construct it falls in (`ThemeLintCompiler::problem`: a line of the compiled PHP is not one of the source).
- `Theme\ThemePreview` renders a NON-active theme for one request, decided in `ThemeManager::initialize()`:
  an editor with `sections.theme`, inside the scope Studio registers (`Studio\Themes\CanvasScope`: shell/canvas/
  palette/draft preview, canvas htmx re-renders; never `/wire` chrome), on a request whose own URL — or, for a canvas
  re-render, whose same-host Referer — carries `?studio_theme=<key>` (`ThemePreview::PARAM`). Per VIEW, never per user
  or session: a user-wide flag once rendered a half-built theme on the owner's other Studio tabs. The per-user cache
  entry (`stored`/`store`, 10 min) is only Flute AI's hand-off to the tab that ran it, which moves it into its own
  canvas URL and clears it; or on a read-only site (`app.demo`), the visitor's cookie `ThemePreview::VISITOR_COOKIE` naming an installed theme (per visitor by design; the page cache is off there); or
  the signed `X-Flute-Theme-Check` header (`app.key` HMAC, 120 s) theme_check sends. Such a response carries
  `X-Flute-Theme` + `no-store`, never enters the page cache (`PageCacheStore::buildKey`), and a render error adds
  `X-Flute-Theme-Error` (`ExceptionHandler`). A valid check token is honoured for the ACTIVE theme too (it renders as
  it is, with the same headers), and only a check response lists the top-level views it rendered in
  `X-Flute-Theme-Views` (comma-separated, render order, at most 40). Admin paths, CLI and `FLUTE_WORKER` never preview. Pinned by
  `tests/Unit/Core/Theme/ThemePreviewTest`, `ThemeAuthoringTest`.
- `Theme\ThemeHealth` watches a theme for 10 minutes after ANY activation — `ThemeActions::activateTheme` /
  `installTheme` arm it, so Studio, the admin theme list, the marketplace and the assistant's `activateTheme` are all
  covered: the third exception whose file, or the `(View: …)` path the view engine itself appended (read only from a
  `ViewException`, as the part it added to the wrapped message — the rest of a message may repeat request input), is
  under `app/Themes/<that theme>/` (`ExceptionHandler`; previews and checks do not count) re-activates the previous theme, `standard` if that one
  cannot be activated, and when no activation goes through at all the theme rows are switched to `standard` directly
  (`force()`), so the failing theme never stays live. Every step is logged (`theme.health: …`, `theme.reverted: …`)
  and every `admin.boss` user gets a notification. The switch-back itself is not watched (the failing theme must
  never become the «way back»), and activating `standard` ends the watch. `ponytail:` the counter is get/set (a race
  costs one extra error); an override that breaks only for signed-in users is caught after three of them saw it.
  Pinned by `tests/Unit/Core/Theme/ThemeHealthTest`; the whole loop (activate → 3 × 500 → previous theme → notice)
  runs in the AI module's e2e `markup.e2e.cjs`.
- `frame` and `zones` are inherited along `extends` (`FrameSchema::inherited`); a child redeclares a key to change it.
- Frame zones: a layout places `section_zone_regions('shell.*')` regions in its own containers; keep `#main`, `#modals`, `#alerts-container`, `#mobile-sidebar-toggle`, `#sidebar-nav`, `#sidebar-overlay` in the layout, outside regions.
- Frame settings per view too: `?studio_frame=header.layout:side;content.width:wide` (`ThemePreview::frame()`, same gate
  as the theme, merged over the theme's stored values in `FrameEditor::get` and still cleaned by the schema). Each theme keeps its own frame (Studio `AGENTS.md`, «Frame per theme»), shared by every page of that theme: show a sidebar on one Studio tab this way, never by patching the draft.
- A theme may ship `preview.webp` (16:10, about 1280×800) in its folder root: the admin Themes cards and the theme page show it for themes that are not active (`ThemePreviewImage`, served by `admin/themes/{key}/preview.webp`). The active theme keeps its live iframe.

## 4. Blade rules

- Escaping: `{{ }}` always. `{!! !!}` only for markup the **server itself built** — `{!! $sections['head'] !!}`,
  editor output already sanitized server-side. Any user/DB string through `{!! !!}` is stored XSS.
  ❌ `{!! $user->name !!}` ✅ `{{ $user->name }}`
- i18n: `__('key')`, or `@t('key')` / `@lang('key')` (both compile to `__()`). Never concatenate a
  translated string into HTML unescaped.
- Directives available: `@at`, `@bundle`, `@store`, `@asset`, `@t`, `@lang`, `@nonce`, and the conditionals
  `@auth`, `@guest`, `@can`, `@cannot`. Register more only via `Template::addDirective()`.
- **A new `<script>` — only with `@nonce`** (`<script @nonce>`, `<script src="…" @nonce>`; PHP `CspNonce::attribute()`, foreign markup `CspNonce::sign()`; `type="application/json"`/`ld+json` need none). Every HTML answer carries `script-src 'nonce-…' 'strict-dynamic' 'wasm-unsafe-eval'` (`Http\CspNonce`, `HeadersListener`): report-only by default (`POST /csp-report` → `security` log), enforced by `app.csp_enforce` (Settings → Security). No `on*=`, `hx-on`, `javascript:`, htmx trigger filters `[…]` or `js:` values — code from a string. Instead: `flute-actions.js` (`data-img-error`, `data-select-on-focus`, `data-async-css`, `data-password-toggle`, `data-stepper`, `data-reload-page`, `data-hide-closest`, `data-copy-toast`, `data-submit-on-change`, `data-no-submit`, `data-reload-on-return`, `data-loaded-class`, `data-success-close|event|reload`, `data-request-reset`), `flute-bridge.js` (`data-poll-awake[="seen parent idle view"]`, `data-change-ignore="<selector>"`), wire `data-wire-prompt`, or a delegated listener in the feature's script. `ThemeLint` refuses both; `ScriptPolicyMarkupTest` holds core and `standard` to it.
- The nonce is per response. An htmx request sends the page's own in `X-Flute-Nonce` and is rendered with it (scripts run, `hx-head` sees the same tags; `flute-bridge.js`, `prefetch.js`) — never honoured without `HX-Request`, which the page cache never keeps. HTML kept across requests carries its nonce along (`CspNonce::carry()`, widget cache); a 304 drops the policy headers so the browser keeps its stored pair.
- View composers: a **global** `composer('*')` in `HandlesBladeSetup` injects `$sections` on every view.
  Adding another `'*'` composer costs a callback on every render — scope composers to real view names.
- Reserved variable names: `sections` (global composer), `app`, `errors` (shared globals). Naming a
  local variable `$sections` gets it clobbered and usually surfaces as "offset on string".
- `prependTemplateToSection` / `prependYoyoToSection` / `prependToSectionDeferred` store a closure; it is
  rendered when the first view asks for `$sections` (`resolvedSectionPushes()`), so a response without a
  view (JSON, redirect, page-cache hit) never renders it; on a public htmx partial `footer`/`navbar*` ones are
  skipped (not in that answer). Read pushes through that method, never `$this->sectionPushes` directly.
- Sections are pushed from PHP (`prependToSection`, `prependTemplateToSection`) and consumed in a
  layout as `@stack('name')` **plus** `{!! $sections['name'] !!}` — keep both when adding a slot.
- SEO head (standard `layouts/app` via `Seo\SeoHead`, `Seo\JsonLd`; `tests/Unit/Core/Seo`): title = DB page → `@section('seo_title')` as is (hand-written, Studio SEO) → `@section('title')` put in `app.title_template` (`:title — :site`; a title already naming the site stays); image → `app.og_image`.
  Robots: maintenance → `noindex, nofollow`; route `defaults: ['_noindex' => true]` → `noindex, follow` and out of `/sitemap.xml`; else DB page → `@section('robots', '…')` → `app.robots` — never a second robots meta via `@push('head')`.
  A full page may set `$_seoCollection = true` for a CollectionPage or `$_seoEntity` to a public Schema.org node with `@type` for the page's mainEntity. The layout links it to the canonical WebPage. Use `SeoHead::excerpt(...)` to take the first nonempty public description or rendered text. Keep private and personalized data out of the head. Canonical = `app.url` + path with only `page` > 1 and a valid `lang`; `hreflang` per language (`?lang=xx`, `SeoHead::langTag`: `br` → `pt-BR`) + `x-default`. Studio pages advertise only their source and complete, current translations. The canvas, Open Graph and JSON-LD follow the predominant content language even if the interface is in another language. JSON-LD `WebPage` on every full page, `WebSite` + `Organization` on `/`, none in htmx partials; a module adds its node with `{{ json_ld([...]) }}` and links `JsonLd::id('website'|'organization')`. `<x-breadcrumbs>` carries `BreadcrumbList` microdata. Icons: `Seo\AppIcons` makes PNG 192/512/maskable 512/apple 180/favicon 32+16 into `public/assets/uploads/app-icons` with GD on a settings save that changes `app.icon` or `app.logo` (source: `app.icon`, else a raster logo; an SVG logo only through `SvgSanitizer`, under ImageMagick resource limits, and only when the renderer passes a gradient+stroke probe — ImageMagick's own MSVG, without librsvg, fails it); `/manifest.webmanifest` (`ManifestController`, registered by `SitemapServiceProvider`) lists them, else the SVG logo; `head-links` swaps `favicon.ico` for them once they exist.

## 5. Assets

- Entry: `@at(tt('assets/sass/app.scss'))`. `tt()` prefixes `Themes/<current-theme>/`, so the expression
  goes through theme fallback like a view. Partials are `@import`ed from `app.scss`, or listed in theme.json `scoped_styles` (§3) when only some pages need them.
- Register master SCSS appends with `addScssFile(..., 'main')` in the provider's `boot()` so CLI warmup and HTTP requests use the same cache key. Keep request-specific styles scoped to their views (§3).
- Path rules (`AssetResolution::applyAssetReplacement` → `resolveFilePath`):
  - `assets/…` first segment → served from `public/`, URL gets `?v=<filemtime>` (cache busting is automatic).
  - `Themes/<t>/assets/<type>/<rest>` → resolved across the theme hierarchy (`findAssetWithFallback`).
  - Only the **leading** `app/` is stripped, exactly once (`preg_replace('#^/?app/#', …, 1)`). An inner
    `app/` segment survives. Pinned by `tests/Unit/Core/Template/AssetResolutionPathTest.php`.
    ❌ (old bug) `assets/scripts/app/main.js` → `assets/scripts*.js`, 404 with no log; ✅ `app/Modules/X/Resources/assets/scripts/app/main.js` → `Modules/X/Resources/assets/scripts/app/main.js`
  - `..` segments and paths escaping `app/` are rejected — do not "fix" a path by adding `../`.
- `public/assets/js/htmx/idiomorph.js` is a build of the Idiomorph fork (sources and tests outside this repo, branch `flute`, upstream v0.8.0): edit there and copy the built file, never edit it here. Same global and options as upstream, plus `data-morph-key` (siblings paired and moved with the fewest moves), `data-morph-ignore` / `data-morph-preserve` (whole node) and `data-morph-preserve|keep="attr …"` read from the node already on the page, never from incoming HTML, `preserveAttributes`, `keepDirtyValues`, `callbacks.beforeMorph|afterMorph`; inserted scripts run while `htmx.config.allowScriptTags` is not `false`.
- Images: `@at('Themes/…/assets/images/x.svg')` emits a tag; resized variants land in `public/assets/img/cache`.
- `Autoprefixer` (`assets.autoprefix`) is ours and runs in debug too: one left-to-right read that puts a `-webkit-` twin before the few declarations in its table and rebuilds nothing, so it cannot lose syntax it does not know. Its tables follow the reference Autoprefixer's data for one stated floor of browsers (in the class header, with the command to review it).
- SCSS compiles at runtime with scssphp 2 into `public/assets/css/cache/<sha1>.css` (+ a `cache_stale`
  last-good mirror and a dependency manifest). `TemplateScssCompiler` is the only class that touches the library. In dev **or** debug the compile is inline and mtime-driven
  across the whole `@import` tree, so a partial edit rebuilds on reload; prod serves stale-while-revalidate.
- scssphp 2 follows dart-sass, with `@import` only (`@use` and `math.div` are not there yet) and no cache between compiles (a full theme or admin bundle takes 0.2–0.4 s on a laptop with the copy in `packages/scssphp/scssphp`, patched for speed). A descriptor at-rule (`@property`, `@view-transition`, `@counter-style`, `@position-try`, `@page`) goes at the top level or straight inside `@media`: inside a selector its body is wrapped in that selector and browsers drop it. `tag#{&}__x` nests under the parent (`.block tag.block__x`); for a bare `tag.block__x` write `@at-root tag#{&}__x`. `&:hover &__x` repeats the whole parent, ancestors included: under `.page .card` it never matches, write `&:hover .card__x`. `/` between plain values is kept as written (`grid-area: 1 / 1`; `width: 100% / 3` reaches the browser invalid); it divides when a variable or parentheses are involved, and `#{$w} / 9` keeps the slash.
- **Refresh command: `php flute cache:clear`.** It wipes `assets/css|js/cache`, `cache_stale`, `bundle`,
  `img/cache` and `storage/app/views`. ❌ `php flute template:clear` only removes compiled Blade — it does
  **not** recompile SCSS/JS.

## 6. Theme tokens and styling

- Kit-owned: `--fui-*` tokens, `<x-*>` component internals, the hard bans — see `app/Core/UI/AGENTS.md`
  §2 and §10. Do not restyle kit internals from a theme stylesheet.
- Theme-local: `assets/sass/theme/_variables.scss` (`--transition`, `--max-content-width`, `--sidebar-width`,
  `@property` animatable vars) and layout/page/component partials under `assets/sass/`.
- Runtime colors come from the DB via `views/partials/colors.blade.php` → CSS custom properties per
  `dark`/`light`, every value passed through `ThemeCssValueSanitizer`. Add a color as a sanitized custom
  property there, never as a hardcoded hex in a component.

## 7. Dev workflow

- `php flute serve`. Live reload is injected automatically when `is_development()`; it long-polls
  `/_dev/reload-stamp`. `.scss/.css` → in-place `<link>` swap; `.blade.php/.php` → `<body>` morph with
  scroll/field/focus restore (a re-fetch answered after an htmx swap moved the address is dropped and asked again,
  or it would put the old page back); `.js` → full reload. Suppressed on `?studio` and on the morph re-fetch. A client-built node with an `id` and `data-hr-keep` survives the morph as it is.
  It draws no UI: state goes out as `flute:hr` events and shows in the dev indicator pill
  (`app/Core/Debug/Profiler/CONTRACT.md` §6); pause / resume is in the indicator panel
  (`localStorage.__flute_hr_paused`). A poll answered while paused is dropped, applied on resume.
- `@asset()` appends `?v=<mtime>` to css/js/images (not fonts: a preload must match the stylesheet's URL). Any `?v=`
  is `immutable` (`index.php`; `.htaccess` re-sets `no-gzip` on the `.br` rewrite's 2nd pass; an asset built during a request gets its `.br` after the response, `Precompressed::defer()` … `flush()`, at once in CLI; the Docker images have the brotli extension and send the copy: `docker/nginx/default.conf` by a rewrite to an internal location, the `Caddyfile` by `precompressed`), so is `assets/img/cache/sizes/`; else css/js 304, fonts a year, images a week. Who compresses HTML and how the head's `<link rel="preload">` go out early (103 from FrankenPHP, `Link` behind a CDN) is `Core/Delivery` (`delivery.compression` / `delivery.early_hints`, `auto`): a self-check of `app.url` every 6 h (`storage/app/delivery.json`) — PHP stops compressing in the encodings the server uses; `DeliveryCheck::report()` = findings + config snippets as data (no DB/session/admin), server ones (`DeliveryAdvisor`) and PHP ones (`RuntimeAdvisor`: OPcache, JIT, limits, realpath, cache backend; no timestamps advice under `FLUTE_DOCKER=1`, which `docker/Dockerfile` sets for an image that checks them on purpose; under FrankenPHP the lines are Caddyfile `php_ini`, not `php.ini`) — one source for «About the system», the dashboard, the setup checklist and the installer; `probe: false` reads only the kept answer. A failed check is retried after 10 min, not 6 h. A repeated page must hash the same (`HeadersListener::etagOf` drops CSRF tokens and kit field ids) or it never gets a 304.
  `@bundle` rebases relative `url()`; kit scripts load as `@bundle`s (`'bundle' => true`), not High-priority module tags. New URL → `@asset`. `@bundle` takes `<folder>/bundles.json#<name>` for the files that declaration lists under the name (relative to its folder, in order; JS). A checkout declares the sources, a bundle-only module package ships the same file pointing at its prebuilt `dist/<name>.js`, so the choice is the declaration's, not the runtime's. A name that is not declared or misses a file is left out whole with an error in the `templates` log.
- Nothing changed after an edit, in order: SCSS/JS → `php flute cache:clear`; Blade only → `template:clear`;
  new component file or new theme → `cache:clear` (component map is cached 1h, view finder caches negatives);
  CLI verification reading stale code → `php -d opcache.enable_cli=0 flute …`.

## 8. Traps

- `@endif@if(...)` glued on one line breaks Blade compilation — newline between them, or move into `@php`.
- `$sections` is injected by a global composer; a local `$sections` is silently overwritten.
- A section read in PHP and printed with `{{ }}` is escaped twice (`Rock &amp;amp; Roll` in `<title>`): the page already escaped it. A layout reads it with `\Flute\Core\Template\SectionText::of('title')` (decoded, then `{{ }}` escapes once — raw and escaped input give the same output, markup stays text), never with `View::yieldContent()`; `tests/Unit/Core/Template/SectionTextTest`. The standard theme has the `head` stack and no `header` stack: `@push('header')` goes nowhere; robots come from `@section('robots')`.
- Inside the Studio canvas (`?studio=canvas`, editors only) each view's root elements carry `data-fs-view="<view name>"`
  (`Studio\Inserts\ViewTrail`); visitor HTML never does — do not style or script against it.
- Dev PHP revalidates opcache every ~2 s: a Blade file edited and requested within that window can render the old
  compiled view. Wait or clear `storage/app/views` before judging an edit.
- `CachingViewFinder` caches **negative** lookups until the cache is cleared — a newly added view can 404 until `cache:clear`.
- A new `<x-*>` in a theme is not registered until the component cache expires or is cleared.
- `url()` returns a Stringable object: `json_encode(url(...))` yields `{}` — cast to `(string)` first.
- Theme SCSS import paths and the `flute` namespace are registered once per process (`setupThemeNamespaces` is
  `static $initialized`); switching theme mid-request does not re-register them. A previewed theme is resolved before
  that (`Template::initTheme` → `ThemeManager::initialize` → `ThemePreview::resolve`), so a preview gets its own.
  Module view overrides are the exception: decided per request (§2), with the theme hierarchy the process booted with.
- A compiled view that was just run is re-read by opcache only after its revalidate interval: a theme file changed
  on disk shows a few seconds later, not on the next request.
- The first file under a new `views/modules/<namespace>/` changes the finder's hints, so it is picked up at once; a
  later file added to an existing directory waits for `CachingViewFinder::bump()` (or `cache:clear`) like any new view.
- `Template` and `TemplateAssets` are container singletons; a resident worker keeps both for hundreds of requests.
  `clearSectionPushes()` runs per request or section markup accumulates. `addScssFile()` / `addImportPath()` are
  idempotent and keep one list per context (`main`, `admin`): never reach for `getCompiler()->setImportPaths()`,
  it would hold for every later request. The context itself is asked per request (`Template::assetContext()`).
  `clearSectionPushes()` also forgets which styles and scripts the last page printed and its form errors;
  `addNamespace()` skips a path the finder already has; the legacy live endpoint is set per request
  (`useLiveEndpoint()`: the site's by default, the admin's from `AdminServiceProvider::bootRequest`).
- `@at()` on a file that does not exist returns an **empty string** — a typo'd asset fails silently.

## 9. Known gaps

- `theme.json` is not schema-validated: an unknown or misspelled key is ignored with no warning. Verify by
  reading `ThemeManager`/`AssetResolution` for the exact key name before shipping.
- `api_version` is advisory only — a theme targeting a newer core still loads and simply misbehaves.
- No asset build step: `assets/scripts/*.js` must be plain ES served as-is, no npm imports, no TS/JSX.
  Vendor libraries are committed pre-minified.
