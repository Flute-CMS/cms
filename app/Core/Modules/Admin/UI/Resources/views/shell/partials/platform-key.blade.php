@php
    /**
     * Flute key banner: the site is not bound to the Flute platform, so updates,
     * the marketplace and Flute AI are off. Only for whoever can fix it (admin.boss).
     * Hidden for the browser session after a confirmed dismiss — never for good,
     * the key is foundational. Lives outside #screen-container, so it survives
     * in-admin navigation; screens that already say "needs a key" hide it (CSS :has).
     * The script below also drives the key modal (FluteKeySurface): shader hero,
     * paste-to-check, success swap.
     */
    try {
        $keyCan = (bool) $shellCan('admin.boss');
        $keyStore = app(\Flute\Core\Platform\Storage\PlatformInstallationStore::class);
        // The platform dropped this installation: say so even when a key is still saved.
        $keyRevoked = $keyCan && $keyStore->isRevoked();
        $keyMissing = $keyCan && !$keyRevoked && !$keyStore->isActivated();
    } catch (\Throwable) {
        $keyCan = $keyMissing = $keyRevoked = false;
    }
    $keySurface = \Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface::ID;
    $keyOpen = json_encode(['type' => 'modal']);
@endphp
@if ($keyRevoked)
    <div class="flute-keybar" data-flute-keybar-revoked>
        <div class="flute-keybar__scrim" aria-hidden="true"></div>
        <a class="flute-keybar__main" href="{{ url('/admin/platform/connect') }}" hx-boost="false">
            @include('admin-main-settings::flute-key.mark')
            <span class="flute-keybar__text">
                <b>{{ __('admin-main-settings.platform.revoked_title') }}</b>
                <span>{{ __('admin-main-settings.platform.revoked_text') }}</span>
            </span>
            <x-icon path="sl.linear.arrow-right" class="flute-keybar__arrow" />
        </a>
    </div>
@endif
@if ($keyMissing)
    <div class="flute-keybar" data-flute-keybar>
        <div class="flute-keybar__shader" data-flute-keybar-shader aria-hidden="true"></div>
        <div class="flute-keybar__scrim" aria-hidden="true"></div>
        <button type="button" class="flute-keybar__main" data-flute-surface-open="{{ $keySurface }}" data-surface-params='{{ $keyOpen }}'>
            @include('admin-main-settings::flute-key.mark')
            <span class="flute-keybar__text">
                <b>{{ __('admin-main-settings.flute_key.banner_title') }}</b>
                <span>{{ __('admin-main-settings.flute_key.banner_text') }}</span>
            </span>
            <x-icon path="sl.linear.arrow-right" class="flute-keybar__arrow" />
        </button>
        <button type="button" class="flute-keybar__close" popovertarget="flute-keybar-confirm"
            aria-label="{{ __('admin-main-settings.flute_key.banner_dismiss') }}" title="{{ __('admin-main-settings.flute_key.banner_dismiss') }}">
            <x-icon path="sl.linear.close-circle" />
        </button>
        <div class="flute-keypop" id="flute-keybar-confirm" popover role="dialog" aria-labelledby="flute-keypop-title">
            <p class="flute-keypop__title" id="flute-keypop-title">{{ __('admin-main-settings.flute_key.dismiss_title') }}</p>
            <p class="flute-keypop__text">{{ __('admin-main-settings.flute_key.dismiss_text') }}</p>
            <div class="flute-keypop__actions">
                <button type="button" class="flute-keypop__btn" data-flute-keybar-dismiss
                    popovertarget="flute-keybar-confirm" popovertargetaction="hide">{{ __('admin-main-settings.flute_key.dismiss_confirm') }}</button>
                <button type="button" class="flute-keypop__btn is-primary" autofocus
                    popovertarget="flute-keybar-confirm" popovertargetaction="hide"
                    data-flute-surface-open="{{ $keySurface }}" data-surface-params='{{ $keyOpen }}'>{{ __('admin-main-settings.flute_key.dismiss_connect') }}</button>
            </div>
        </div>
    </div>
    <script @nonce>
        try { if (sessionStorage.getItem('flute-keybar') === 'hidden') { document.querySelector('[data-flute-keybar]').hidden = true; } } catch (e) {}
    </script>
@endif
@if ($keyCan)
    <script type="module" @nonce>
        const SRC = @json(asset('assets/js/libs/paper-shaders.js'));
        const SURFACE = @json($keySurface);
        const SPEED = 0.12;
        // Screens that carry their own "needs a Flute key" state; refreshed after the key changes.
        const LOCKS = '[data-platform-key-lock], [data-flute-component="marketplace-no-key"], [data-flute-component="update-no-key"], [data-ai-paywall]:not([hidden])';
        const $ = (s, r = document) => r.querySelector(s);
        // The success ring's sweep angle has to be typed to animate (the asset pipeline drops CSS @property).
        try { CSS.registerProperty({ name: '--key-sweep', syntax: '<angle>', inherits: false, initialValue: '360deg' }); } catch (e) {}

        // ── Shader: lazy, only on screen, paused in hidden tabs; the CSS gradient
        //    underneath stays for reduced motion, save-data and no WebGL.
        const calm = () => matchMedia('(prefers-reduced-motion: reduce)').matches
            || !!$('.flute-shell[data-reduced-motion="true"]')
            || !!(navigator.connection && navigator.connection.saveData);
        const webgl = (() => { try { return !!document.createElement('canvas').getContext('webgl2'); } catch (e) { return false; } })();
        let lib = null;
        const load = () => (lib ??= import(SRC));

        async function mount(box, speed = SPEED) {
            const host = box && $('[data-flute-keybar-shader]', box);
            if (!host || host.dataset.mounted || calm() || !webgl) return null;
            host.dataset.mounted = '1';
            let mod;
            try { mod = await load(); } catch (e) { return null; }
            const colors = () => [1, 2, 3, 4].map((i) => mod.getShaderColorFromString(getComputedStyle(box).getPropertyValue('--keybar-c' + i).trim()));
            const shader = new mod.ShaderMount(host, mod.meshGradientFragmentShader, {
                u_fit: 2, u_scale: 1, u_rotation: 0, u_offsetX: 0, u_offsetY: 0,
                u_originX: 0.5, u_originY: 0.5, u_worldWidth: 0, u_worldHeight: 0,
                u_distortion: 0.8, u_swirl: 0.3, u_grainMixer: 0, u_grainOverlay: 0.03,
                u_colors: colors(), u_colorsCount: 4,
            }, undefined, speed, 0);
            requestAnimationFrame(() => box.classList.add('is-live'));
            addEventListener('flute:theme-changed', () => requestAnimationFrame(() => shader.setUniforms({ u_colors: colors() })));
            return shader;
        }

        const bar = $('[data-flute-keybar]');
        if (bar && 'IntersectionObserver' in window) {
            let shader = null, seen = false, hot = false;
            const run = () => shader && shader.setSpeed(seen && !document.hidden ? (hot ? SPEED * 3 : SPEED) : 0);
            new IntersectionObserver(async ([entry]) => {
                seen = entry.isIntersecting;
                if (seen && !shader) shader = await mount(bar);
                run();
            }).observe(bar);
            document.addEventListener('visibilitychange', run);
            const main = $('.flute-keybar__main', bar);
            main.addEventListener('pointerenter', () => { hot = true; run(); });
            main.addEventListener('pointerleave', () => { hot = false; run(); });
        }

        // ── Session dismiss (only from the confirm popover).
        document.addEventListener('click', (e) => {
            if (!e.target.closest?.('[data-flute-keybar-dismiss]')) return;
            try { sessionStorage.setItem('flute-keybar', 'hidden'); } catch (err) {}
            document.querySelectorAll('[data-flute-keybar]').forEach((n) => { n.hidden = true; });
        });

        // ── Key modal: mount the hero shader and focus the field once the surface lands.
        const onModal = (cb) => {
            const mo = new MutationObserver(() => {
                const hero = $('#flute-admin-overlay [data-flute-key-hero]');
                if (hero && !hero.dataset.seen) { hero.dataset.seen = '1'; mo.disconnect(); cb(hero); }
            });
            mo.observe(document.body, { childList: true, subtree: true });
            setTimeout(() => mo.disconnect(), 10000);
        };
        document.addEventListener('click', (e) => {
            if (!e.target.closest?.(`[data-flute-surface-open="${SURFACE}"]`)) return;
            onModal((hero) => {
                mount(hero);
                setTimeout(() => $('[data-flute-key-input]')?.focus(), 60);
            });
        });

        // Paste = check: a pasted key is submitted right away (Enter works too).
        const check = (input) => { if (input.value.trim().length >= 8) input.form?.requestSubmit(); };
        document.addEventListener('paste', (e) => {
            const input = e.target.closest?.('[data-flute-key-input]');
            if (input) setTimeout(() => check(input));
        });
        document.addEventListener('click', async (e) => {
            const btn = e.target.closest?.('[data-flute-key-paste]');
            if (!btn) return;
            const input = $('[data-flute-key-input]');
            try { input.value = (await navigator.clipboard.readText()).trim(); check(input); } catch (err) { input.focus(); }
        });
        document.addEventListener('input', (e) => {
            if (!e.target.closest?.('[data-flute-key-input]')) return;
            const err = $('[data-field-error="flute_key"]');
            if (err) err.hidden = true;
        });

        // The success view keeps the input view's height: no jump when it swaps in.
        let keyH = 0;
        document.addEventListener('submit', (e) => {
            const body = e.target.closest?.('#flute-key-body');
            if (body) keyH = body.offsetHeight;
        }, true);
        // "Open marketplace" navigates; the modal steps out of the way.
        document.addEventListener('click', (e) => {
            if (e.target.closest?.('#flute-admin-overlay a[data-flute-key-done]')) $('#flute-admin-overlay .flute-admin-overlay__close')?.click();
        });

        // ── After connect / disconnect.
        document.body.addEventListener('flute:platform-key', (e) => {
            if (e.detail && e.detail.connected) {
                document.querySelectorAll('[data-flute-keybar]').forEach((n) => n.remove());
                const ov = $('#flute-admin-overlay');
                const body = $('#flute-key-body', ov || document);
                if (ov && body) {
                    // The form went away with the swap: retitle the dialog and move Done into the footer.
                    const title = $('[data-surface-title]', body);
                    const heading = $('.flute-admin-overlay__title', ov);
                    if (title && heading) { heading.textContent = title.textContent.trim(); title.remove(); }
                    const footer = $('.flute-admin-overlay__footer', ov);
                    const done = $('.flute-key__done-actions', body);
                    if (footer && done) { footer.replaceChildren(...done.children); footer.hidden = false; done.remove(); }
                    if (keyH) body.style.minHeight = keyH + 'px';
                    mount($('[data-flute-key-hero]', body), SPEED * 4).then((s) => s && setTimeout(() => s.setSpeed(SPEED), 1400));
                    $('[data-flute-key-done]')?.focus();
                }
            }
            // Settings keeps its open section: swap just the key row there.
            if ($('[data-flute-component="settings-flute-key"]') && window.FluteAdminTables) {
                window.FluteAdminTables.reloadComponent('settings-flute-key');
                return;
            }
            const screen = document.getElementById('screen-container');
            if (screen && window.htmx && screen.querySelector(LOCKS)) {
                window.htmx.ajax('GET', location.pathname + location.search, { target: '#screen-container', swap: 'outerHTML' });
            }
        });
    </script>
@endif
