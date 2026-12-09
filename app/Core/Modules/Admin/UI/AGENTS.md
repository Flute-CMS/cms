# AGENTS.md — Admin UI kit pieces (wizard, charts, picker, grouped rows, icon packs)

Scope: the shared admin components built from `UI/Schema`, `UI/Support`, `UI/Table` and `UI/Resources/assets`.
Screen/runtime rules stay in `../AGENTS.md`; tokens, SCSS, Blade and client-JS rules in `../Resources/AGENTS.md`.

## 1. Wizard (in-page)

For anything with an external connection or >3 dependent fields. ONE component for every admin wizard:
`Component::make('wizard')` + the step types below (views `ui/schema/wizard*.blade.php`, SCSS `ui/_wizard.scss`,
client `UI/Resources/assets/admin-wizard.js`). Users: `Server/Pages/ServerAddPage.php` (Game · Address · Plugins ·
Done — ≤4 short step names; the connection check keeps its parent's `current`; the record is created before the
step that needs it), `ServerImportPage.php` (connect a hosting panel — from the add wizard's step 1 with
`from=add`, or from the «Хостинг-панели» tab; its «Servers» step is one review: panel servers already on the site,
matched by `Support/PanelMatch` (identifier → ip:port → unique port behind a bind/LAN address), are linked, the
rest imported), `ServerPanelLinkPage.php` (link one existing server: Panel · Server, address match preselected,
pick stashed under a one-time token; unlink = `unlinkPanel` on the server page), `ServerDatabasePage.php` +
`Support/PluginConnect.php` (Plugin · Database, shared by the wizard and the server «Plugins» tab:
`PluginConnect::step()` = heading + form; edits start prefilled, secrets never echoed, a stored password follows
only an unchanged target; a known plugin sets the integration key itself — only «Другой плагин» asks for
«Ключ модуля», with the keys of installed modules in the hint), `Payment/Pages/GatewayAddPage.php` (one ready provider and nothing to install → it opens on «Валюта»; the only card of the provider step is picked already),
`NotificationTemplates/Pages/NotificationBroadcastPage.php` (Audience · Message · Review · Sent; the audience step also holds the channels and a live "Will reach: N" line, `broadcast.js`),
`Telegram/Pages/TelegramSetupPage.php` (`/admin/telegram`: Bot · Setup · Sign-in · Done — the ONE place the site bot is
connected; Settings → Notifications shows only its status row `admin-telegram::settings-row`, Socials → Telegram, the
broadcast hint and ⌘K lead here; bot setup runs only in POST actions, the setup step reads the stored result).

- **Page, not surface.** `Router::page('/admin/x/add', XAddPage::class)`; the step is `?step=<key>` so refresh
  and Back work. Schema = one `Component::make('wizard', 'x-add')->props([...])->children([...step])`, part of the
  page (sidebar and top bar stay; location is the top bar's breadcrumb — the wizard renders no crumb of its own).
  Props: `title` (the wizard's name, shown quietly above the steps), `exitUrl` (Cancel and Esc go there), `steps`
  (`[['key','label','href'?,'error'?], …]` — label ≤2 words, never truncated), `current`, `docs` (a docs path, as `page-header` takes it: a Documentation link beside Cancel), `wide` (960px column for
  a grid of choices; default 720px), `tabs` (a hub's `page-tabs` list: the strip spans the full content width like on
  the hub's other screens, only the step keeps the narrow column).
- **Step indicator:** numbered dot + full name per step, equal connectors stretched across the column; done = a
  drawn check (a link back when the step has `href`), current = ink dot, a failed check or a visible validation
  error turns the current dot red by CSS (or pass `'error' => true`). When the names do not fit (container
  < 560px, or measured overflow → `.is-compact`) it becomes "Шаг 2 из 3 · База" over a segmented bar. One step
  = no indicator. On `wizard-done` every step reads as done and Cancel disappears.
- **Step heading:** first child, `Component::make('wizard-heading')->props(['title' => …, 'lead' => …])`. The title
  names the step's one question or statement — never interpolate a record name into it (`Где база Другой
  плагин?`); names go in the `lead`. `docs` (a docs path, as for `page-header`) adds a «Документация» link
  under the lead. Its h1 takes focus on every step change and the tab title becomes
  "Шаг 2 из 4 · Адрес — …".
- **Footer:** `Component::make('wizard-footer')->props(['back' => url, 'label' => key])` as the **last child of the
  step's `Form`** — its primary is `type=submit`; a step without a form passes `href` instead; `hidePrimary` for
  choice steps (the choice is the action); `secondary` (`['label','href']`) for a quiet second way out;
  `data` adds data attributes. Back left, primary right; sticky to the bottom of the viewport while the step is
  taller than it. `label` is the step's verb — `admin.wizard.continue` («Далее»), «Проверить связь»,
  «Проверить и подключить», «Импортировать» — never an icon on the primary. While the step posts, the primary
  shows the busy spinner and stays busy until the next step replaces it (`admin-tables-actions.js`).
- **Validation:** client-side the wizard only checks `required` fields: on submit (inline messages in the field
  slots, focus on the first — never the browser bubble), then on blur once the step has shown an error; typing
  clears that field's error. Everything else is the step handler: each step form posts to a page action
  (`?_action=addX`) that validates, stores the answers and returns `ActionResult::location(next step url)` — or
  `validationErrors([...])` (`'_form' => msg` for controls that are not kit fields, e.g. tiles, and for a failed
  live test: the form-level message sits right above the footer). Answers that must not ride in URLs (passwords)
  go to the cache under a wizard token carried in every step URL (`?w=`, `Support/ServerAddDraft`; not the session,
  which is last-writer-wins); a step that lacks earlier answers falls back to the first missing
  step in `schema()`.
- **Keyboard:** Enter submits the step (native form); Esc (outside open menus/dialogs) and Cancel leave to
  `exitUrl`, asking first when the step has input (`admin.wizard.leave`).
- **Choices are the content:** real imagery tiles (game art, logos) with a search (`[data-tile-scope]` /
  `[data-tile-search]` / `[data-tile-name]`, `Server/Resources/assets/js/server-plugins.js`), not icon cards.
  Game step: every mod `ServerGames::options()` knows (= the query drivers' games) plus «Другая игра» (`other`, A2S)
  last; search matches `ServerGames::aliases()` (кс, mc…). A pointer click on a card moves on; arrow keys only
  select, Enter moves on. Covers are local 2:3 files
  (`public/assets/img/games/covers/{mod}-{300,600}.{avif,webp}`, sources in its README; no hotlinking), name on a
  blurred band. The shipped line `admin-server.add.game.about.<mod>` is the card's tooltip; no hover card over the
  neighbouring tiles. The add-server wizard keeps the wide column on every step so the stepper never jumps. Payment providers (`Payment/Support/ProviderPicker`, `payment-provider.js`): radio cards with the provider's catalogue art, ready drivers first, then installable modules (site region first; search + region chips); the footer primary takes the picked card's verb («Установить и продолжить»), «Подробнее» its product page; an install shows progress on the card and polls `?_fragment=gateway-add-install` until the new driver exists, then goes to «Валюта». The marketplace card / product page use the same runner: state `installing` = a busy primary polling `GET /admin/marketplace/install-status?slug=` (`marketplace.js`), `failed` = the reason + «Повторить».
- **Test step:** `wizard-checks`. Render it with `url` → `<step url>&_fragment=<its id>`: first paint shows a
  spinner row, the client fetches the fragment (the generic `[data-scan-url]` loader), and `schema()` runs the
  slow probe only when `_fragment` equals that id, returning the same component with `checks`
  (`[['label','status' => ok|fail|warn|skip,'detail']]`) and `retry` (the step url). Call `session()->close()`
  before a slow probe so other clicks don't queue on the session lock; keep what it learned in the cache.
  A failed check never blocks Continue unless the next step cannot work without it — say so in an alert.
  A `hint` marks the failure as not blocking: it shows under the checks and the stepper dot stays neutral, not red.
- **Review step** (optional, before an irreversible action): the answers as a `fact-list` (the done steps in the indicator
  link back to change them), and a primary that names the action with its scope («Отправить 12 людям»).
- **Success:** `wizard-done` — one block, no icon tile: `title` = the outcome as a heading («Сервер «X» добавлен»),
  `text` = one status line with a dot in `tone` (`success|warning|danger`), `action` (`['label','href']`) = one
  quiet fix for that status («Проверить снова»), `facts` = the summary (fact-list items), children = next actions
  (primary first).
- Motion: a shell swap to another step of the same wizard (same component id) is morphed in place by
  `admin-wizard.js` — header, stepper and footer stay mounted (step classes change, so dots and connectors
  transition), the old content slides out ∓24px while the new slides in ±24px (forward →, Back/browser Back ←,
  `--dur-3` `--ease-in-out`), the column height eases, the footer rides the animated bottom, focus lands on the
  new heading afterwards; the column width eases when `wide` toggles. Full document loads use the view
  transition `flute-wizard-step`. Reduced motion: instant swap.
- Links landing on a tab use `#tab-<index>` (a bare `#2` breaks htmx's anchor scroll). A tab with a `key` prop is addressed by that key instead (`#tab-plugins`): the server page gives every tab one, core and module alike, so a link holds whichever sections a server has; links to it go through `ServerViewPage::tabUrl()`.
- A tab switched by the user is written to the address as `#tab-<index>` (or its `key`) (`history.replaceState`, no history step): a reload or a sent link opens the same tab; without a fragment the tab remembered in `localStorage` opens. Both are applied before the first paint by the inline `ui.schema.partials.tab-restore` between the tab list and the panels (the bundle comes too late: the first tab used to flash); a new tab group includes it there too. An action that saved a record living on another tab opens it: `->reload('<tabs id>')->event('flute:tabs.open', ['id' => '<tabs id>', 'tab' => <index>])`; a reloaded tab group comes back on the tab it was on, with fresh badges. The confirmation dialog (`fluteConfirm`) ignores clicks for 400 ms after it opens — the second click of a double click is not an answer.
- Never a JSON textarea: `Fields\KeyValue` (`name[i][key|value]`, `KeyValue::parse()`) for free-form arguments.
- A hand-written window opener passes its record as `data-row-id`; `data-surface-params` is for the rest (`type`, a step, a filter). A key `id` inside the params replaces the window's own id and the window answers 404.
- A window that changes what a list under it shows reloads that list itself. When it can be opened over several pages, the opener names the list: `openSurface($id, ['record' => …, 'reload' => '<component id>'])`, the window carries it through its forms and adds `->reload($id)` to its results (a reload of a component the page does not have is a no-op).
- A schema `Component::make('<type>')` needs `admin::ui.schema.<type>`; a kit `<x-*>` name is not a schema type and the window answers 500.

## 2. Charts (the one chart kit; no ApexCharts, no chart libraries)

SVG, no dependencies: `UI/Resources/assets/charts-{format,tip,core,cartesian,round,card,spark}.js` (loaded in that
order by `shell-chrome`), styles `ui/_charts.scss`. Types: `bar` (grouped,
`stacked`, `highlight: 'max'`, hatched null = "no data"), `line` / `area` (`curve: 'straight'`, nulls break
the line), `hbar` (ranking), `sparkline` (`mode: 'bars'`, `openLast`), `donut` (≤4 slices + "Other"), `meter`
(`series: [[v]]`, `max`). Series 0 is the accent, the rest are neutrals; `tone: positive|negative|caution|muted`.

| Need | Use |
|---|---|
| Static chart | `<x-admin::chart type="bar" :labels :series x="date" :format="['style'=>'currency','currency'=>'RUB']" />` (`x`: category, date, week, month, hour; `max`, `min`, `reverse` (smaller drawn higher — a place in a ranking), `yAxis`, `legend`, `empty`, `key`). On a public page: `<div class="flute-viz" data-flute-chart='{json}'>` + `@include('ui::partials.chart-assets')` (the chart sheet with the theme's tokens mapped, then the chunks) |
| Card + period switch + filters + stat row | `<x-admin::chart-card source="x.y" :params :filters :periods period="7d" url-state />`, or schema `chart` with the same props (`data`/FluteChart for a static one) |
| Data source | `ChartSources::register('x.y', 'perm', fn (ChartPeriod $p, array $params): array => [...])` → `labels`, `x`, `series`, optional `stats` (`label`, `value`, `of`), `note`, and `empty` with `emptyLink` (`href`, `label`: the way out of an empty chart); on `/admin/analytics` a source's period number is a sum unless it sets `aggregate` (`avg`, `max`), `totalText` shows that number written out (a duration) instead of the bare figure, and `alert` (`text`, optional `href` + `action` label) raises one warning above all the charts, for data that stopped coming. Bucket with `$p->labels()`, `$p->collect()`; validate `$params` (query input) |
| Inline sparkline (~88×22, no axes, hover tooltip) | `<x-admin::spark source="x.y" :params period="24h" mode="bars" />` (lazy: every spark on screen loads in one `GET /admin/ui/sparks?b=[…]`; all-zero/no data = flat hairline, forbidden = nothing) or `:series` for static data |
| Spark column in a table | `Column::make('k', 'label')->width('112px')->spark('x.y', fn (array $row) => ['id' => $row['id']], '24h', 'bars')` |
| Stat strip on a list page (≤64px, scrolls on phones) | schema `spark-strip` / `<x-admin::spark-strip :items>` (`sparks: false` = numbers only, no sparkline or chart dialog — the Players list; `follows: '<table id>'` = fetched again with that table's filters whenever its filter form is sent): `label`, `source`, `params`, `period` (30d), `agg` (sum/avg/max/last; a source `total` wins), `good: up|down`, `type`. Shows value, delta vs the previous period, a spark; a click opens the full chart card (lazy) in a `<dialog>` |
| One link above the home greeting | `HomeWidget::for(HomeWidget::SLOT_HERO, …)` returning a `home-pill` component (`label`, `href`, `icons`: icon paths); only the first one is shown |
| Chart on the dashboard | `TrendWidget::add('id', 'x.y', 'title', $priority, $options)` → home "Trends" row, hidden without data in 90 days or without the source permission |
| Entity rows for a source | `ChartRows::totals(Entity::class, 'createdAt', 'created_at', $period, ['amount' => 'amount'], fn ($q) => …)` — one `{count, amount}` per bucket, counted and summed in SQL; `ChartRows::fetch()` + `$period->collect()` only when a reduce cannot be a COUNT/SUM; `$period->previous()` for deltas |
| JS | markup `[data-flute-chart='{json}']` mounts itself (also after htmx swaps); `FluteCharts.render(el, cfg)`, `.update(el, cfg)` (tween, or crossfade on a new shape); `[data-flute-count]` counts up |

- Endpoint `GET /admin/ui/chart/{source}` (`can:admin` + the source's permission). The card keeps its choice in
  the `flute_chart_<key>` cookie (first paint is right) and, with `url-state`, in `<key>_period|_from|_to|_<filter>`.
- A chart with a `data-chart-key` tweens from its previous numbers when an htmx swap or poll re-renders it. Legend chips (series filters) show only for 2+ named series and sit under the card stat row (`[data-viz-legend]`), else above the plot.
- Motion reads `--dur-*` (zero under reduced motion); tooltips are keyboard reachable (focus + arrows) and tap-able.
- Visually hidden content goes in a block box (`.flute-viz__sr` is a `<div>` around the data table): a `<table>` ignores `height`/`overflow`, so an sr-only table stretched `.flute-shell__main` and left blank scroll below the footer.
- Registered sources: `server.players`, `servers.online` (Server), `users.signups` (Players), `payments.revenue|paid|avg_check`, `promo.uses` (Payment).
- Management lists show numbers, not charts: a `sparks: false` strip, a number column instead of a spark column (Players, Servers); overview and record pages may get one or two full chart cards below the primary content, and only when the data exists.

## 3. Choosing entities: `Fields\Picker` — never a `Select` for roles, permissions, users…

`Picker::make('roles', $label)->source('roles')` · `->source('permissions')` (values = names the actor holds) ·
`->source('users')` (any SelectRegistry alias → remote search) · `->options([$v => ['label','desc','group','color']])` ·
`->only($ids)` (narrow; selected values stay) · `->single()`. Posts `name[]` + `name__present` (single: `name`) like
the old multiple Select. Sources: `UI/Support/PickerSources` (`register('x', fn() => [...])` for modules); list sources
render ≤200 rows. Settings: `->props(['source' => 'roles'])` on a select/multiselect. JS: `picker:change` bubbles;
instance `el.flutePicker`. A module's remote source that matches more than columns (an id in another table): `app(SelectRegistry::class)->register('x', ['permission' => …, 'rows' => fn (string $q, int $page): array => [['value', 'text', 'desc', 'image'], …]])` (`image`: a face before the label, '' for the first letter) — the select endpoint returns those rows as they are. Files: `ui/schema/field-picker`, `js/picker/{core,render}.js` + entry `js/picker.js` (order in `admin::ui.partials.picker-scripts`), `ui/_picker.scss` (popover = menu tokens).

## 4. Grouped rows (parent / child)

A list whose records belong to groups shows them under collapsible group header rows — no
separate "groups" screen (reference: `Packages/Server/Pages/ServerListPage.php`).

```php
Table::make('servers-table')
    ->rows($rows)->footer(false)                 // grouped lists show every record, unpaginated
    ->groupBy('groups', [                         // row key: one group key, or a list (listed under each)
        ['key' => 3, 'label' => 'EU', 'color' => '#1570ef', 'meta' => '2 of 4 online'],
    ], 'admin-server.groups.ungrouped')           // trailing section for rows without a group; null = only when non-empty
    ->groupActions([RowAction::make('renameGroup', 'x.rename')->icon('sl.linear.pen')])  // header buttons, id = group key
    ->groupDrop('moveToGroup')                    // rows draggable onto another group: posts {id, group, from}
    ->groupEmptyText('x.group_empty');            // placeholder row of an empty group
```

- Works in the grid and in `cardView()`: the same bar heads a `<tbody data-flute-group>` or a
  `<section class="flute-cardgroup">`. Rows keep the query's order (sort) inside each group;
  under a search/filter, groups without a match disappear.
- Collapse is per browser in the `flute_tg_<table id>` cookie, read server-side
  (`GroupsRows::groupedRows()`), so the first paint and every fragment reload are right. The
  toggle is a `<button aria-expanded>`; header actions are always shown: a group has no other way to be edited.
- A header action may carry fixed params (`->prop('params', ['dir' => 'up'])` → `data-action-params`)
  and hide per group with `visibleWhen(fn(array $group) => …)` (the group bucket: key, label, rows).
- Dragging is a shortcut only: always offer the same move as a row action + modal for
  keyboard and touch users. Client: `admin-tables-groups.js`; styles: `ui/_table-groups.scss`;
  markup: `ui/schema/table-group-head`, one row/card per `table-row` / `table-card` partial.

## 5. Choosing an icon pack: `Support\IconPackField`

A pack of a registered `Flute\Core\Support\IconPacks` kind (ranks today; a module registers its own) is chosen
with one block — never a bare select of directory names:

```php
IconPackField::make(
    kind: 'ranks', name: 'ranks', id: 'server-form-ranks-packs', label: __('…'), value: $server->ranks,
    lang: 'admin-server.ranks_upload',
    uploadUrl: url('/admin/servers/upload-ranks'), deleteUrl: url('/admin/servers/delete-ranks'),
    describe: self::describeRanks(...),          // optional: the kind's own items and count line
);
```

- It is a `stack` (fragment `id`) of a `Select` whose rows are `ui/iconpack/option` (name, first icons, count),
  one `when` per pack holding `ui/iconpack/ribbon` (every icon as a lazy fixed-size `<img>` — an SVG is never
  inlined — in a scrolling grid; an item without `url` is drawn as `label` in `color`), and `ui/iconpack/upload`.
  Styles `ui/_iconpack.scss`, client `admin-tables-uploads.js` (`[data-iconpack-*]`).
- Upload and deletion show only to holders of the kind's `permission`; the routes are the caller's
  (`POST archive` → `{success, message, pack}`, `POST pack` → `{success, message}`; both `csrf` + the same
  permission) and call `IconPacks::store()` / `delete()`. Deletion is a quiet text button behind the kit confirm;
  a built-in pack has none, a pack in use (`IconPackKind::$usage`) shows how many records hold it instead.
- After either the client reloads only the fragment with `?<name>=<pack>` — the form builder must prefer that
  query value over the stored one (`ServerFormBuilder::ranksFields()`), and the swap fires `change` on the
  select so the save bar and `when` groups follow. Inside a modal the whole surface is re-rendered instead.
- `$lang` keys: `count` (plural), `builtin`, `files_only`, `broken`, `missing`, `delete`, `delete_confirm`,
  `in_use` (plural), `empty`, `dropzone`, `hint`, `button`, `success`.

## Picking instead of typing

- A value that names something the site already has is picked, never typed: `Form\Fields\Picker` with `->source()` — list sources `roles`, `permissions`, `site-pages` (pages and plain routes, value = path; `PickerSources::register()` for a module's own) or a `SelectRegistry` alias (`users`, `players`, `servers`, `server-groups`, `gateways`, `modules`, `socials`). `users` lists everyone the admin user list shows, the staff member and equal ranks included; rank is enforced by the action that changes a user. `users-manageable` (only users strictly below the actor's rank) is for a picker whose every choice must be manageable — the role-members one. `->allowCustom()` keeps free entry next to the list (an external address, a `/news/*` pattern).
- A short closed set that fits one row is `Form\Fields\Chips` (settings control `chips`; `icons` prop = value => icon path, `images` prop = value => picture URL drawn instead of the label, `emoji` prop = the admin may type an emoji of their own), not a dropdown. A few options that each need a line of explanation or a sample are settings control `radio` (stacked, `hints` prop = value => translation key, `previews` prop = value => `{srcs, text}`); like `select` it stores only an offered value.
- Every settings save (`SaveSectionAction`, module settings pages, the e-mail layout, the AI `SettingsWrite`) runs `SaveSectionAction::typedNumbers()` first, and the persister stores exactly what it checked. A one-value control posted as a list, or a `multiselect`/`chips` posted as one value, is refused beside the field and never coerced (`translatable`, `tags` and `name[key]` inputs are exempt); only the AI `SettingsWrite` takes one value or null for a multi-choice field as a list of one or none. A `number` reads the same from a form string and a JSON value: an int, a float or a numeric string (`"0587"`, `"587.0"`), finite; a boolean, null or list is refused. With an integer `step` prop (`['step' => 1]`) it takes whole values only; without it, fractions pass. A value outside `min`/`max` is refused beside the field.
- The admin's own values (preset terms, amounts, sizes) are never a hard-coded set of chips: `Form\Fields\ValueList` (settings control `list`, props `type` `number`|`text`, `min`/`max`, `maxItems`). Posts one comma-separated `name` (the no-JS control), `js/input/value-list.js` draws it as chips (Enter adds, × removes); `ValueList::parse()` reads it, `SaveSectionAction::typedNumbers()` refuses beside the field — the AI `SettingsWrite` goes through it too.
- Rows of several columns (a module's list of tracked values, prices per term) are never a textarea of `a | b | flags` lines: `Form\Fields\Repeater` (settings control `repeater`, props `columns` = `{key, label, type text|number|select|switch, required, translatable, options, min, max, maxlength, pattern, unique, placeholder, width, hint, detail}` — `hint` is the header tooltip and the switch title, for a column whose short name needs a sentence; `detail` moves the column to a labelled second line of the row, for a row too wide for one line; `placeholder` may be a map keyed by the row's value in the column named by `placeholderBy`, for a built-in default that differs per row, `maxRows`, `spare`). Posts `name[i][col]` + `name[i][_order]` + `name__present` — without JS a blank spare row adds, an emptied row goes, the position box reorders; `js/input/repeater.js` adds/removes/moves. `Repeater::parse()` types and checks the rows (`typedNumbers()`, the persister and `SettingsWrite` — which takes the whole list — all go through it); a translatable cell is a string or a locale map, read it with `Repeater::text()`. Reading an older format: set `->value(rows)` on the definition.
- One choice from a short closed set (rate mode, bonus kind, a driver's `in:` list of ≤ 4) is `Form\Fields\ButtonGroup` — segments, no clear cross; `Chips` posts a list. Two inputs under two `when` blocks never share a `name`: `when` hides, it does not disable (promo: `value_percent` / `value_amount`, picked by `type` in `PromoSaver`).
- A number carries its unit in the field: `Input::suffix('FC')` — the site balance unit is `config('lk.currency_view')`, a currency amount takes the currency code. Currency codes are picked from `Currency/Support/CurrencyCodes::options()` with `allowCustom()`.

## Module action forms in the admin modal

- An action declared once as `Surfaces\Values\Field[]` (the site draws it with `ui::partials.fields`) is drawn in an admin `Form` with `Form\ActionFields::map($fields, $formId)`: the same names post from both hosts, `showIf` becomes `when` wrappers. The term field is the kit's `<x-duration-field>` through `admin::ui.schema.partials.action-duration`: the label with its required mark is the admin's, the unit select is upgraded by the admin select (`unitAttributes` → `data-select`), the presets read as a segmented control (`sass/ui/_datakit.scss`), and the amount is never `required` for the browser, so an empty term comes back from `Field::check()` as the error under the field. `Field::MULTI` (several options, `name[]`, a list back) maps to a multiple select; two consecutive `half` fields under the same `showIf` share one line (`grid` of 2) — an amount and its upper bound.
- Never render a site partial that holds `<x-fields.*>` tags (`ui::partials.fields`, `ui::partials.action-form`) from an admin request: Blade binds an alias to a view when it compiles, the admin has its own `fields.*` components, and the compiled file is shared — the site would then draw admin inputs until the view cache is cleared.
- A surface modal loads the `script[src]` its view emits (`@at(...)`) once per page, skipping a src the page already has: the body arrives through a `<template>`, which runs nothing. Such a script guards itself against a second run and finds its form by a data attribute, not by load order.
- The modal lifts a form's submit into its footer (of several forms, the one with a primary submit; else the first) and ties it back by `form="<id>"`: a script that renames or hides the button looks it up by that attribute, and hides it with `style.display` (`[hidden]` loses to the button's own display).
