@extends('flute::layouts.oauth')

@section('title')
    {{ $client->name }} · {{ transConfig('app.name') }}
@endsection

@push('styles')
    <style>
        .oauth-consent {
            position: relative;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 16px;
            overflow: hidden;
        }

        .oauth-consent__shader {
            position: fixed;
            inset: auto 0 0 0;
            height: 60%;
            z-index: 0;
            pointer-events: none;
            opacity: 0.5;
            -webkit-mask-image: linear-gradient(to top, rgb(0 0 0 / 0.9) 25%, transparent);
            mask-image: linear-gradient(to top, rgb(0 0 0 / 0.9) 25%, transparent);
        }

        .oauth-consent__shader canvas {
            position: absolute;
            inset: 0;
            width: 100% !important;
            height: 100% !important;
        }

        .oauth-consent__card {
            position: relative;
            z-index: 1;
            width: 420px;
            max-width: 100%;
            background: color-mix(in srgb, var(--secondary, #1f1f1e) 88%, transparent);
            backdrop-filter: blur(20px) saturate(1.2);
            -webkit-backdrop-filter: blur(20px) saturate(1.2);
            border: 1px solid color-mix(in srgb, var(--text, #e6e5e0) 9%, transparent);
            border-radius: 18px;
            padding: 32px 28px 24px;
            box-shadow: 0 32px 90px rgba(0, 0, 0, .55), inset 0 1px 0 color-mix(in srgb, var(--text, #e6e5e0) 6%, transparent);
        }

        .oauth-consent__brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            margin-bottom: 20px;
        }

        .oauth-consent__chip {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .oauth-consent__chip--client {
            background: color-mix(in srgb, var(--accent, #d97757) 16%, transparent);
            border: 1px solid color-mix(in srgb, var(--accent, #d97757) 28%, transparent);
            color: var(--accent, #d97757);
            font-weight: 600;
            font-size: 17px;
        }

        .oauth-consent__chip--app {
            font-size: 26px;
            color: var(--accent, #d97757);
        }

        .oauth-consent__chip--app img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .oauth-consent__arrow {
            color: color-mix(in srgb, var(--text, #e6e5e0) 30%, transparent);
            display: flex;
            font-size: 18px;
        }

        .oauth-consent__title {
            text-align: center;
            font-size: 18px;
            line-height: 1.3;
            font-weight: 600;
            margin: 0 0 4px;
            color: var(--text, #e6e5e0);
            text-wrap: balance;
        }

        .oauth-consent__sub {
            text-align: center;
            color: color-mix(in srgb, var(--text, #e6e5e0) 60%, transparent);
            font-size: 14px;
            line-height: 1.5;
            margin: 0 0 20px;
        }

        .oauth-consent__sub b {
            color: color-mix(in srgb, var(--text, #e6e5e0) 82%, transparent);
            font-weight: 600;
        }

        .oauth-consent__account {
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid color-mix(in srgb, var(--text, #e6e5e0) 9%, transparent);
            border-radius: 12px;
            padding: 8px 12px;
            margin-bottom: 20px;
        }

        .oauth-consent__account-av {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            flex: 0 0 auto;
            object-fit: cover;
        }

        .oauth-consent__account-av--fb {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 600;
            color: var(--accent, #d97757);
            background: color-mix(in srgb, var(--accent, #d97757) 16%, transparent);
        }

        .oauth-consent__account-body {
            flex: 1;
            min-width: 0;
        }

        .oauth-consent__account-name {
            font-size: 13px;
            line-height: 1.35;
            margin: 0;
            color: var(--text, #e6e5e0);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .oauth-consent__account-mail {
            font-size: 12px;
            line-height: 1.35;
            margin: 1px 0 0;
            color: color-mix(in srgb, var(--text, #e6e5e0) 45%, transparent);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .oauth-consent__switch {
            flex: 0 0 auto;
            background: none;
            border: none;
            padding: 4px 2px;
            font: inherit;
            font-size: 12px;
            color: var(--accent, #d97757);
            cursor: pointer;
            border-radius: 4px;
        }

        .oauth-consent__switch:hover {
            text-decoration: underline;
        }

        .oauth-consent__switch:focus-visible {
            outline: 2px solid var(--accent, #d97757);
            outline-offset: 2px;
        }

        .oauth-consent__label {
            font-size: 12px;
            line-height: 1.4;
            color: color-mix(in srgb, var(--text, #e6e5e0) 48%, transparent);
            margin: 0 0 8px;
        }

        .oauth-consent__scopes {
            list-style: none;
            margin: 0 0 18px;
            padding: 0;
            border: 1px solid color-mix(in srgb, var(--text, #e6e5e0) 9%, transparent);
            border-radius: 12px;
            overflow: hidden;
        }

        .oauth-consent__scopes li {
            display: flex;
            gap: 12px;
            padding: 13px 14px;
        }

        .oauth-consent__scopes li + li {
            border-top: 1px solid color-mix(in srgb, var(--text, #e6e5e0) 8%, transparent);
        }

        .oauth-consent__scope-ic {
            color: color-mix(in srgb, var(--text, #e6e5e0) 62%, transparent);
            font-size: 18px;
            flex: 0 0 auto;
            margin-top: 1px;
        }

        .oauth-consent__scope-title {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: var(--text, #e6e5e0);
            line-height: 1.35;
        }

        .oauth-consent__scope-desc {
            display: block;
            font-size: 12.5px;
            color: color-mix(in srgb, var(--text, #e6e5e0) 48%, transparent);
            line-height: 1.4;
            margin-top: 2px;
        }

        .oauth-consent__note {
            display: flex;
            gap: 8px;
            align-items: flex-start;
            margin-bottom: 22px;
        }

        .oauth-consent__note-ic {
            color: color-mix(in srgb, var(--text, #e6e5e0) 42%, transparent);
            font-size: 15px;
            flex: 0 0 auto;
            margin-top: 1px;
        }

        .oauth-consent__note p {
            font-size: 12px;
            color: color-mix(in srgb, var(--text, #e6e5e0) 45%, transparent);
            margin: 0;
            line-height: 1.5;
        }

        .oauth-consent__note b {
            color: color-mix(in srgb, var(--text, #e6e5e0) 68%, transparent);
            font-weight: 500;
            word-break: break-all;
        }

        .oauth-consent__actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .oc-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 44px;
            padding: 0 20px;
            border-radius: 11px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            transition: transform .12s var(--ease-out, ease), background .18s ease, filter .18s ease;
            font-family: inherit;
        }

        .oc-btn:active {
            transform: translateY(1px);
        }

        .oc-btn:focus-visible {
            outline: 2px solid var(--accent, #d97757);
            outline-offset: 2px;
        }

        .oc-btn--ghost {
            background: transparent;
            border-color: color-mix(in srgb, var(--text, #e6e5e0) 14%, transparent);
            color: var(--text, #e6e5e0);
        }

        .oc-btn--ghost:hover {
            background: color-mix(in srgb, var(--text, #e6e5e0) 8%, transparent);
        }

        .oc-btn--primary {
            background: var(--accent, #d97757);
            color: #fbeee8;
        }

        .oc-btn--primary:hover {
            filter: brightness(1.06);
        }

        .oauth-consent__who {
            text-align: center;
            font-size: 11.5px;
            line-height: 1.5;
            color: color-mix(in srgb, var(--text, #e6e5e0) 40%, transparent);
            margin: 20px 0 0;
        }
    </style>
@endpush

@push('content')
    <div class="oauth-consent">
        <div class="oauth-consent__shader" id="oauth-shader"
            data-shader-src="@asset('assets/js/libs/paper-shaders.js')" aria-hidden="true"></div>

        <div class="oauth-consent__card">
            <div class="oauth-consent__brand">
                <span class="oauth-consent__chip oauth-consent__chip--client">{{ mb_strtoupper(mb_substr($client->name ?: '·', 0, 2)) }}</span>
                <span class="oauth-consent__arrow"><x-icon path="sl.linear.transfer-horizontal" /></span>
                @php($__logo = config('app.logo'))
                <span class="oauth-consent__chip oauth-consent__chip--app">
                    @if (!empty($__logo))
                        <img src="{{ asset($__logo) }}" alt="{{ transConfig('app.name') }}">
                    @else
                        <x-icon path="sl.linear.plug-circle" />
                    @endif
                </span>
            </div>

            <h1 class="oauth-consent__title">{{ $client->name }}</h1>
            <p class="oauth-consent__sub">
                {!! __('auth.oauth.consent.wants_access', [':app' => '<b>' . e(transConfig('app.name')) . '</b>']) !!}
            </p>

            <div class="oauth-consent__account">
                @if ($user->getAvatarUrl() !== '')
                    <img class="oauth-consent__account-av" src="{{ $user->getAvatarUrl() }}" alt="" width="30" height="30">
                @else
                    <span class="oauth-consent__account-av oauth-consent__account-av--fb">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                @endif
                <div class="oauth-consent__account-body">
                    <p class="oauth-consent__account-name">{{ $user->name }}</p>
                    @if (!empty($user->email))
                        <p class="oauth-consent__account-mail">{{ $user->email }}</p>
                    @endif
                </div>
                <form method="post" action="/logout">
                    <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
                    <input type="hidden" name="redirect" value="{{ $authorizeUrl }}">
                    <button type="submit" class="oauth-consent__switch">{{ __('auth.oauth.consent.change_account') }}</button>
                </form>
            </div>

            <p class="oauth-consent__label">{{ __('auth.oauth.consent.app_will_access') }}</p>
            <ul class="oauth-consent__scopes">
                @foreach ($scopes as $scope)
                    <li>
                        <span class="oauth-consent__scope-ic"><x-icon path="{{ $scope['icon'] }}" /></span>
                        <span>
                            <span class="oauth-consent__scope-title">{{ $scope['title'] }}</span>
                            @if (!empty($scope['desc']))
                                <span class="oauth-consent__scope-desc">{{ $scope['desc'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>

            <div class="oauth-consent__note">
                <span class="oauth-consent__note-ic"><x-icon path="sl.linear.shield-check" /></span>
                <p>
                    {!! __('auth.oauth.consent.will_redirect', [':domain' => '<b>' . e($redirectHost) . '</b>']) !!}
                    {{ __('auth.oauth.consent.wont_access') }}
                </p>
            </div>

            <form method="post" action="/oauth/authorize" class="oauth-consent__actions">
                @foreach ($hidden as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">

                <button type="submit" name="decision" value="deny" class="oc-btn oc-btn--ghost">
                    {{ __('auth.oauth.consent.cancel') }}
                </button>
                <button type="submit" name="decision" value="approve" class="oc-btn oc-btn--primary">
                    {{ __('auth.oauth.consent.approve') }}
                </button>
            </form>

            <p class="oauth-consent__who">{{ __('auth.oauth.consent.protected_by', [':app' => transConfig('app.name')]) }}</p>
        </div>
    </div>

    <script type="module" @nonce>
        (async function () {
            const el = document.getElementById('oauth-shader');
            if (!el) return;
            const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
            if (conn && conn.saveData) return;
            const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            let mod;
            try { mod = await import(el.dataset.shaderSrc); } catch (e) { return; }

            const cssVar = (n, fb) =>
                getComputedStyle(document.documentElement).getPropertyValue(n).trim() || fb;

            function rgbToHsl(c) {
                const [r, g, b] = c;
                const max = Math.max(r, g, b), min = Math.min(r, g, b);
                let h = 0, s = 0; const l = (max + min) / 2;
                if (max !== min) {
                    const d = max - min;
                    s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
                    switch (max) {
                        case r: h = (g - b) / d + (g < b ? 6 : 0); break;
                        case g: h = (b - r) / d + 2; break;
                        default: h = (r - g) / d + 4;
                    }
                    h /= 6;
                }
                return [h, s, l];
            }
            function hue2rgb(p, q, t) {
                if (t < 0) t += 1; if (t > 1) t -= 1;
                if (t < 1 / 6) return p + (q - p) * 6 * t;
                if (t < 1 / 2) return q;
                if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6;
                return p;
            }
            function rotateHue(c, deg) {
                const [h0, s, l] = rgbToHsl(c);
                let h = (h0 + deg / 360) % 1; if (h < 0) h += 1;
                const q = l < 0.5 ? l * (1 + s) : l + s - l * s;
                const p = 2 * l - q;
                return [hue2rgb(p, q, h + 1 / 3), hue2rgb(p, q, h), hue2rgb(p, q, h - 1 / 3), c[3]];
            }
            function mix(a, b, t) {
                return [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t, 1];
            }

            // Same "mesh" preset as the admin AI panel shader (data-shader-type="mesh").
            function uniforms() {
                const a = mod.getShaderColorFromString(cssVar('--accent', '#d97757'));
                const s = mod.getShaderColorFromString(cssVar('--secondary', '#30302e'));
                return {
                    u_fit: 2, u_scale: 1, u_rotation: 0, u_offsetX: 0, u_offsetY: 0,
                    u_originX: 0.5, u_originY: 0.5, u_worldWidth: 0, u_worldHeight: 0,
                    u_distortion: 0.9,
                    u_swirl: 0.35,
                    u_grainMixer: 0.06,
                    u_grainOverlay: 0.04,
                    u_colors: [s, mix(s, a, 0.35), mix(s, rotateHue(a, 16), 0.6), mix(s, a, 0.15)],
                    u_colorsCount: 4
                };
            }

            const shader = new mod.ShaderMount(el, mod.meshGradientFragmentShader, uniforms(), undefined, reduced ? 0 : 0.14, 0);
            window.addEventListener('flute:theme-changed', () => shader.setUniforms(uniforms()));
        })();
    </script>
@endpush
