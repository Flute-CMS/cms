@php
    // Same whitelists the shell applies to its own root element: an unknown
    // cookie value used to reach <html> verbatim, so a stale scheme name left
    // the page and the shell on two different accents.
    $htmlTheme = in_array(cookie()->get('theme', 'dark'), ['light', 'dark'], true)
        ? cookie()->get('theme', 'dark')
        : 'dark';
    $htmlScheme = in_array(cookie()->get('color-scheme', 'default'), ['default', 'ember', 'amber', 'sage', 'ocean', 'mauve', 'ruby'], true)
        ? cookie()->get('color-scheme', 'default')
        : 'default';
    $htmlMotion = cookie()->get('reduced-motion', 'false') === 'true' ? 'true' : 'false';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLang() }}" data-theme="{{ $htmlTheme }}"
    data-color-scheme="{{ $htmlScheme }}"
    data-reduced-motion="{{ $htmlMotion }}">

<head>
    <title>
        {{ ( empty($crumbRecord) ? '' : $crumbRecord . ' · ' ) . \Flute\Core\Seo\SeoHead::title(empty($title) ? '' : (string) __((string) $title), (string) config('app.name'), (string) config('app.title_template', ':title — :site')) }}
    </title>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="wire_url" content="{{ route('wire.action') }}">
    <meta name="color-scheme" content="dark light">
    <meta name="site_url" content="{{ config('app.url') }}">
    {{-- historyCacheSize 0: back/forward always hits the server so #shell-progress can run
         (cache hits skip XHR and never arm the indicator). --}}
    <meta name="htmx-config"
        content='{"defaultFocusScroll":false,"scrollIntoViewOnBoost":false,"refreshOnHistoryMiss":false,"historyCacheSize":0}'>

    <link rel="icon" href="@asset('favicon.ico')">
    <link rel="shortcut icon" href="@asset('favicon.ico')">
    <link rel="apple-touch-icon" href="@asset('favicon.ico')">
    {{-- Preloaded so the first paint uses Geist instead of swapping it in later. --}}
    <link rel="preload" href="@asset('assets/fonts/geist/Geist-latin.woff2')" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="@asset('assets/fonts/geist/Geist-cyrillic.woff2')" as="font" type="font/woff2" crossorigin>

    {{-- Four parts of one stylesheet — keep this order, it IS the cascade. --}}
    @at('Core/Modules/Admin/Resources/assets/sass/admin.scss')
    @at('Core/Modules/Admin/Resources/assets/sass/admin-ui.scss')
    @at('Core/Modules/Admin/Resources/assets/sass/admin-shell.scss')
    @at('Core/Modules/Admin/Resources/assets/sass/admin-modules.scss')

    @bundle([
        'Core/UI/Resources/assets/kit/css/components/toast.css',
        'Core/UI/Resources/assets/kit/css/components/data-display.css',
        'Core/UI/Resources/assets/kit/css/components/duration-field.css',
        'Core/UI/Resources/assets/kit/css/components/notch.css',
        'Core/UI/Resources/assets/kit/css/components/fx.css',
        'Core/UI/Resources/assets/kit/css/lightbox.css',
    ], 'css')

    <style>
        html, body { margin: 0; padding: 0; height: 100%; }
        {{-- --background comes from the head stylesheet; a literal fallback here flashed under dark. --}}
        body { background: var(--background); }
        .flute-shell { width: 100%; }
    </style>

    <script src="@asset('assets/js/htmx/core.js')" defer @nonce></script>
    <script src="@asset('assets/js/libs/a11y-dialog.js')" defer @nonce></script>
    <script src="@asset('assets/js/libs/sortable.js')" defer fetchpriority="low" @nonce></script>
    <script src="@at('Core/Modules/Admin/Resources/assets/js/sortable.js', true)" defer @nonce></script>
    {{-- Floating UI and DOMPurify ride ahead of their users: the select chunks read DOMPurify on their first paint. --}}
    @bundle([
        'assets/js/libs/floating.js',
        'Core/Modules/Admin/UI/Resources/assets/third-party/purify.min.js',
        'Core/Modules/Admin/Resources/assets/js/select/core.js',
        'Core/Modules/Admin/Resources/assets/js/select/build.js',
        'Core/Modules/Admin/Resources/assets/js/select/keys.js',
        'Core/Modules/Admin/Resources/assets/js/select/options.js',
        'Core/Modules/Admin/Resources/assets/js/select/view.js',
        'Core/Modules/Admin/Resources/assets/js/select/lifecycle.js',
        'Core/Modules/Admin/Resources/assets/js/select/manager.js',
        'Core/Modules/Admin/Resources/assets/js/select.js',
    ], 'js')
    @include('admin::ui.partials.picker-scripts')
    <script src="@asset('assets/js/libs/pickr.js')" defer fetchpriority="low" @nonce></script>
    <script @nonce>
        window.AdminAssetLoader = window.AdminAssetLoader || (function () {
            var srcs = {
                tiptap: @json(asset('assets/js/libs/tiptap-editor.js')),
                cropper: @json(asset('assets/js/libs/cropper.js')),
            };
            var styles = { cropper: @json(asset('assets/css/libs/cropper.min.css')) };
            var waiting = {};
            return {
                ensure: function (name, cb) {
                    if (!srcs[name] || waiting[name] === true) return cb();
                    if (waiting[name]) return void waiting[name].push(cb);
                    waiting[name] = [cb];
                    if (styles[name]) {
                        var link = document.createElement('link');
                        link.rel = 'stylesheet';
                        link.href = styles[name];
                        document.head.appendChild(link);
                    }
                    var script = document.createElement('script');
                    script.src = srcs[name];
                    script.onload = function () {
                        var cbs = waiting[name];
                        waiting[name] = true;
                        cbs.forEach(function (fn) { fn(); });
                    };
                    script.onerror = function () { delete waiting[name]; };
                    document.head.appendChild(script);
                },
            };
        })();
    </script>
    @bundle([
        'Core/Modules/Admin/Resources/assets/js/richtext/icons.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/extensions.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/upload.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/toolbar-presets.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/toolbar-menus.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/toolbar.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/modals.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/bubble-position.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/bubble-menu.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/table-menus.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/table-controls.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/ai-kit.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/ai-palette.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/ai-proposal.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/ai.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/variables-menu.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/variables.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/buttons.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/markdown.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/main-fields.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/main-events.js',
        'Core/Modules/Admin/Resources/assets/js/richtext/main.js',
    ], 'js')
    @include('ui::partials.flute-ui-scripts', [
        'bundle' => true,
        'before' => ['Core/Template/Resources/js/flute-bridge.js', 'Core/Template/Resources/js/flute-actions.js'],
        'after' => ['Core/Template/Resources/js/prefetch.js'],
    ])
    <script @nonce>window.FlutePrefetch && window.FlutePrefetch.configure({ ttl: {{ max(0, (int) config('view.prefetch_ttl', 30)) * 1000 }} });</script>
    @include('ui::partials.toast-scripts', ['bundle' => true])
    <script type="module" src="@at('Core/UI/Resources/assets/kit/odometer.js', true)" @nonce></script>
    {{-- Only the data family (relative time, copy value, duration field): the admin runs its own menus, tabs and forms. --}}
    @include('ui::partials.controls-scripts', ['module' => true, 'families' => ['data', 'fields']])
    @include('ui::partials.lightbox')
    <script @nonce>
        window.FluteAdminL10n = {
            cancel: {!! json_encode(__('def.cancel')) !!},
            close: {!! json_encode(__('def.close')) !!},
            confirm: {!! json_encode(__('def.confirm')) !!},
            yes: {!! json_encode(__('def.yes')) !!},
            copied: {!! json_encode(__('def.copied')) !!},
            online: {!! json_encode(__('admin-server.status.online')) !!},
            offline: {!! json_encode(__('admin-server.status.offline')) !!},
            starting: {!! json_encode(__('admin-server.panel.states.starting')) !!},
            action_failed: {!! json_encode(__('def.action_failed')) !!},
            action_forbidden: {!! json_encode(__('def.action_forbidden')) !!},
            action_unconfirmed: {!! json_encode(__('auth.reauth.cancelled')) !!},
            load_failed: {!! json_encode(__('def.load_failed')) !!},
            unsaved_leave: {!! json_encode(__('def.unsaved_leave')) !!},
            unsaved_title: {!! json_encode(__('def.unsaved_changes')) !!},
            unsaved_lost: {!! json_encode(__('def.unsaved_lost')) !!},
            unsaved_discard: {!! json_encode(__('def.unsaved_discard')) !!},
            unsaved_stay: {!! json_encode(__('def.unsaved_stay')) !!},
            archive_drop: {!! json_encode(__('admin-modules.upload.page_drop')) !!},
            // Native select (.flute-sel)
            search: {!! json_encode(__('def.search') . '…') !!},
            clear: {!! json_encode(__('def.clear')) !!},
            no_results: {!! json_encode(__('def.no_results_found')) !!},
            loading: {!! json_encode(__('def.loading') . '…') !!},
            select_option: {!! json_encode(__('def.select_option')) !!},
            add: {!! json_encode(__('def.add')) !!},
            // Chart kit (charts-*.js)
            chart_no_data: {!! json_encode(__('admin.chart.no_data')) !!},
            chart_empty: {!! json_encode(__('admin.chart.empty')) !!},
            chart_other: {!! json_encode(__('admin.chart.other')) !!},
            chart_label: {!! json_encode(__('admin.chart.label')) !!}
        };
    </script>
    @include('ui::partials.elevation')
    @include('admin::ui.partials.tables-scripts', [
        'before' => ['Core/Modules/Admin/UI/Resources/assets/admin-elevation.js'],
        'after' => [
            'Core/Modules/Admin/UI/Resources/assets/admin-fieldkit.js',
            'Core/Modules/Admin/UI/Resources/assets/admin-conditions.js',
            'Core/Modules/Admin/Resources/assets/js/admin-ui/dirty-guard.js',
        ],
    ])
    @include('ui::partials.media-library')
    @include('ui::partials.icon-picker')
    <div hidden
        data-flute-savebar-i18n
        data-message="{{ __('admin.savebar.unsaved') }}"
        data-fields="{{ __('admin.savebar.fields') }}"
        data-fix="{{ __('admin.savebar.fix') }}"
        data-save="{{ __('def.save') }}"
        data-reset="{{ __('admin.savebar.reset') }}"></div>
    {{-- Chart kit: core first, types register into it, cards last. --}}
    @bundle([
        'Core/Modules/Admin/UI/Resources/assets/charts-format.js',
        'Core/Modules/Admin/UI/Resources/assets/charts-tip.js',
        'Core/Modules/Admin/UI/Resources/assets/charts-core.js',
        'Core/Modules/Admin/UI/Resources/assets/charts-cartesian.js',
        'Core/Modules/Admin/UI/Resources/assets/charts-round.js',
        'Core/Modules/Admin/UI/Resources/assets/charts-card.js',
        'Core/Modules/Admin/UI/Resources/assets/charts-spark.js',
    ], 'js')
    @include('admin::ui.partials.i18n-scripts', [
        'before' => [
            'Core/Modules/Admin/UI/Resources/assets/admin-savebar.js',
            'Core/Modules/Admin/UI/Resources/assets/admin-wizard.js',
            'Core/Modules/Admin/UI/Resources/assets/admin-settings-live.js',
            'Core/Modules/Admin/UI/Resources/assets/admin-rate-preview.js',
            'Core/Modules/Admin/UI/Resources/assets/admin-archive-upload.js',
            'Core/Modules/Admin/UI/Resources/assets/admin-archive-drop.js',
        ],
        'after' => [
            'Core/Modules/Admin/UI/Resources/assets/admin-field-ai.js',
            'Core/Modules/Admin/Resources/assets/js/datepicker/util.js',
            'Core/Modules/Admin/Resources/assets/js/datepicker/core.js',
            'Core/Modules/Admin/Resources/assets/js/datepicker/panel.js',
            'Core/Modules/Admin/Resources/assets/js/datepicker/view.js',
            'Core/Modules/Admin/Resources/assets/js/datepicker.js',
            'Core/Modules/Admin/Resources/assets/js/input/color-picker.js',
            'Core/Modules/Admin/Resources/assets/js/input/value-list.js',
            'Core/Modules/Admin/Resources/assets/js/input/repeater.js',
        ],
    ])

    <div hidden
        data-flute-palette
        data-search-url="{{ url('/admin/search') }}"
        data-placeholder="{{ __('search.placeholder') }}"
        data-hint-nav="{{ __('search.hint_nav') }}"
        data-hint-open="{{ __('search.hint_open') }}"
        data-hint-close="{{ __('search.hint_close') }}"
        data-label-recent="{{ __('search.recent') }}"
        @if(ai()->assistant()) data-ask-ai="{{ __('admin.shell.ai.dock.palette_ask') }}" data-hint-ai="{{ __('admin.shell.ai.dock.palette_hint') }}" @endif></div>
    @include('admin::ui.partials.palette-scripts', [
        'after' => [
            'Core/Modules/Admin/UI/Resources/assets/admin-more-menu.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-progress.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-tooltips.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-notifications.js',
            'Core/Modules/Admin/UI/Resources/assets/third-party/marked.min.js',
            'Core/Modules/Admin/UI/Resources/assets/third-party/remend.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-smooth.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-code.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-md.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-scroll.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-session.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-transport.js',
            'Core/Modules/Admin/UI/Resources/assets/shell-ai-store.js',
        ],
    ])
    {{-- Assistant transcript kit, composed bottom-up: shell-ai-parts.js composes
         the blocks above it, shell-ai-message.js builds messages from it. The
         streaming layer (remend, smooth, code, md, scroll) is in the group above;
         highlight.js is lazy (FluteAIBackend.hljs). --}}
    @bundle([
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-primitives.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-reasoning.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-tool.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-steps.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-task.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-question.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-charts.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-widgets.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-refs.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-sources.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-parts.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-message.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-attention.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-menu.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-voice.js',
    ], 'js')
    {{-- Workspace runtime, composed bottom-up: admin-ai.js is boot and wiring
         only and must stay last. --}}
    @bundle([
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-context.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-dock.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-status.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-aside.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-starters.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-thread.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-plan.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-rail.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-wait.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-runview.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-runevents.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-runlist.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-run.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-modes.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-files.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-next.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-queue.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-composer.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-sched.js',
        'Core/Modules/Admin/UI/Resources/assets/shell-ai-memory.js',
        'Core/Modules/Admin/UI/Resources/assets/admin-ai.js',
    ], 'js')

    @stack('styles')
    @stack('head')
</head>

<body @if (!empty($legacyScreen)) hx-ext="morph, head-support, loading-states" @endif>
    @include('admin::components.richtext-icons')
    @php
        // Nav badges: unresolved crashes on "Errors", pending updates on
        // "Updates". Only queried for viewers who can open those screens.
        $shellBoss = user()->can('admin.boss');
        $shellCrashes = $shellBoss
            ? \Flute\Admin\Packages\Diagnostics\DiagnosticsPackage::unresolvedCount()
            : 0;
        $shellUpdates = $shellBoss
            ? \Flute\Admin\Packages\Update\AdminUpdatePackage::availableUpdatesCount()
            : 0;
        // Quiet (not hot) count of site texts still missing a language; cached.
        $shellUntranslated = user()->can('admin')
            ? \Flute\Admin\Packages\Translations\Support\TranslationRows::untranslatedCount()
            : 0;
        // Items waiting in the queues this viewer may work; cached for a moment.
        $shellInbox = app(\Flute\Core\Moderation\InboxTally::class)
            ->count(\Flute\Core\Players\Actor::fromUser(user()->getCurrentUser()));
    @endphp
    @include('admin-ui::shell.product-shell', [
        'shellTheme' => (string) cookie()->get('theme', 'dark'),
        'shellBadges' => [
            'diagnostics' => ['count' => $shellCrashes > 0 ? $shellCrashes : null, 'hot' => $shellCrashes > 0],
            'update' => ['count' => $shellUpdates > 0 ? $shellUpdates : null, 'hot' => $shellUpdates > 0],
            'translations' => ['count' => $shellUntranslated > 0 ? $shellUntranslated : null, 'hot' => false],
            \Flute\Core\Moderation\Surfaces\InboxNav::KEY => ['count' => $shellInbox > 0 ? $shellInbox : null, 'hot' => $shellInbox > 0],
        ],
        'shellContent' => $schemaHtml ?? '',
        'shellRawContent' => !empty($legacyScreen),
        'shellScreenId' => $legacyScreenId ?? null,
        'shellScreenSlug' => $legacyScreenSlug ?? null,
        'shellUserEmail' => (string) (user()->getCurrentUser()?->email ?? user()->getCurrentUser()?->login ?? config('app.name')),
        'shellCan' => static fn (string $cap): bool => user()->can($cap),
    ])
    @at('Core/Modules/Admin/UI/Resources/assets/shell-product-chrome.js')
    @include('admin::ui.partials.nav-scripts')
    @at('Core/Modules/Admin/UI/Resources/assets/shell-product-glide.js')
    @include('ui::partials.fx-scripts')
    @at('Core/Modules/Admin/UI/Resources/assets/shell-aura.js')
    @at('Core/Modules/Admin/UI/Resources/assets/shell-onboarding.js')
    @at('Core/Modules/Admin/UI/Resources/assets/shell-request-error.js')
    <template id="shell-request-error"
        data-network="{{ __('admin.shell.request_error.network') }}"
        data-server="{{ __('admin.shell.request_error.server') }}"
        data-timeout="{{ __('admin.shell.request_error.timeout') }}"
        data-action="{{ __('admin.shell.request_error.action') }}">
        <div class="flute-alert flute-alert--danger" role="alert">
            <span class="flute-alert__icon"><x-icon path="sl.linear.danger-triangle" /></span>
            <div class="flute-alert__body">
                <p class="flute-alert__title">{{ __('admin.shell.request_error.title') }}</p>
                <p class="flute-alert__text"><span data-cause></span> {{ __('admin.shell.request_error.fate') }}</p>
            </div>
            <div class="flute-alert__actions">
                <button type="button" class="flute-ui-button flute-ui-button--secondary" data-retry>
                    <span class="flute-ui-button__label">{{ __('admin.shell.request_error.retry') }}</span>
                </button>
            </div>
        </div>
    </template>

    @if (!empty($legacyScreen))
        {{-- Legacy screens: yoyo + htmx morph/head/loading; skip scripts chrome already loads (double-bind). --}}
        <x-right-sidebar />
        @include('admin::partials.confirmation')

        <script src="@asset('assets/js/htmx/head.js')" defer fetchpriority="low" @nonce></script>
        <script src="@asset('assets/js/htmx/idiomorph.js')" defer fetchpriority="low" @nonce></script>
        <script src="@asset('assets/js/htmx/loadingState.js')" defer fetchpriority="low" @nonce></script>
        <script src="@asset('assets/js/htmx/yoyo.js')" defer @nonce></script>
        <script @nonce>
            document.addEventListener('DOMContentLoaded', function() {
                @php echo Clickfwd\Yoyo\Services\Configuration::javascriptInitCode(false) @endphp
            });
        </script>

        <script src="@asset('assets/js/app/core.js')" defer @nonce></script>
        <script src="@asset('assets/js/app/dom.js')" defer @nonce></script>
        @include('ui::partials.translation-scripts')
        <script src="@asset('assets/js/app/notifications.js')" defer @nonce></script>

        @at('Core/Modules/Admin/Resources/assets/js/helpers.js')
        <script @nonce>
            window.__imageCropperI18n = {
                crop_image: @json(__('def.crop_image')),
                rotate_left: @json(__('def.rotate_left')),
                rotate_right: @json(__('def.rotate_right')),
                flip_horizontal: @json(__('def.flip_horizontal')),
                flip_vertical: @json(__('def.flip_vertical')),
                zoom_in: @json(__('def.zoom_in')),
                zoom_out: @json(__('def.zoom_out')),
                reset: @json(__('def.reset')),
                cancel: @json(__('def.cancel')),
                apply: @json(__('def.apply')),
                free: @json(__('def.free')),
                square: @json(__('def.square')),
                landscape: @json(__('def.landscape')),
                portrait: @json(__('def.portrait'))
            };
        </script>
        @bundle([
            'Core/Modules/Admin/Resources/assets/js/image-cropper.js',
            'Core/Modules/Admin/Resources/assets/js/modals/dialog.js',
            'Core/Modules/Admin/Resources/assets/js/modals/open.js',
            'Core/Modules/Admin/Resources/assets/js/modals/sheet.js',
            'Core/Modules/Admin/Resources/assets/js/modals.js',
            'Core/Modules/Admin/Resources/assets/js/tabs/nav.js',
            'Core/Modules/Admin/Resources/assets/js/tabs/memory.js',
            'Core/Modules/Admin/Resources/assets/js/tabs/reinit.js',
            'Core/Modules/Admin/Resources/assets/js/tabs/content.js',
            'Core/Modules/Admin/Resources/assets/js/tabs/events.js',
            'Core/Modules/Admin/Resources/assets/js/tabs.js',
            'Core/Modules/Admin/Resources/assets/js/popover.js',
            'Core/Modules/Admin/Resources/assets/js/columns.js',
            'Core/Modules/Admin/Resources/assets/js/selection.js',
            'Core/Modules/Admin/Resources/assets/js/script/runtime.js',
            'Core/Modules/Admin/Resources/assets/js/script/dropdowns.js',
            'Core/Modules/Admin/Resources/assets/js/script/tooltips.js',
            'Core/Modules/Admin/Resources/assets/js/script.js',
            'Core/Modules/Admin/Resources/assets/js/file-upload/render.js',
            'Core/Modules/Admin/Resources/assets/js/file-upload/core.js',
            'Core/Modules/Admin/Resources/assets/js/file-upload.js',
            'Core/Modules/Admin/Resources/assets/js/table-search.js',
            'Core/Modules/Admin/Resources/assets/js/confirm.js',
            'Core/Modules/Admin/Resources/assets/js/input/utils.js',
            'Core/Modules/Admin/Resources/assets/js/input/icon-picker.js',
            'Core/Modules/Admin/Resources/assets/js/input.js',
            'Core/Modules/Admin/Resources/assets/js/buttongroup.js',
            'Core/Modules/Admin/Resources/assets/js/radiocards.js',
            'Core/Modules/Admin/Resources/assets/js/translatable.js',
            'Core/Modules/Admin/Resources/assets/js/filters.js',
        ], 'js')

        @stack('scripts')
    @endif

    @include('admin::partials.toasts')

    {{-- Template::prependToSection('footer') sink (the dev live-reload client arrives this way); the array guard is there because `sections` is shared with a global view composer. --}}
    @stack('footer')

    @if (is_array($sections ?? null) && isset($sections['footer']))
        {!! $sections['footer'] !!}
    @endif
</body>

</html>
