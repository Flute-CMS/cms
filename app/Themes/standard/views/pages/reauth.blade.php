<!DOCTYPE html>
<html lang="{{ strtolower(app()->getLang()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ __('auth.reauth.title') }}</title>
    <style>
        :root {
            --font: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            --bg: #fafafa;
            --card: #ffffff;
            --text: #1a1a1a;
            --text-muted: #737373;
            --accent: #2563eb;
            --accent-hover: #1d4ed8;
            --border: #e5e7eb;
            --danger: #b91c1c;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0a0a0a;
                --card: #131313;
                --text: #fafafa;
                --text-muted: #a3a3a3;
                --border: #262626;
            }
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: var(--font);
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem;
            -webkit-font-smoothing: antialiased;
        }

        .card {
            width: 100%;
            max-width: 22rem;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 0.75rem;
            padding: 1.75rem;
        }

        h1 {
            font-size: 1.125rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            letter-spacing: -0.01em;
        }

        p.description {
            color: var(--text-muted);
            font-size: 0.85rem;
            line-height: 1.5;
            margin-bottom: 1.25rem;
        }

        label {
            display: block;
            font-size: 0.78rem;
            font-weight: 500;
            margin-bottom: 0.35rem;
            color: var(--text-muted);
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        input[type="password"] {
            width: 100%;
            padding: 0.6rem 0.75rem;
            border: 1px solid var(--border);
            border-radius: 0.5rem;
            background: transparent;
            color: var(--text);
            font: inherit;
            font-size: 0.9rem;
            outline: none;
        }

        input[type="password"]:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }

        .error {
            color: var(--danger);
            font-size: 0.8rem;
            margin-top: 0.5rem;
        }

        button, a.button {
            display: block;
            text-align: center;
            text-decoration: none;
            width: 100%;
            margin-top: 1rem;
            padding: 0.65rem 1rem;
            background: var(--accent);
            color: #fff;
            border: none;
            border-radius: 0.5rem;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.15s;
        }

        button:hover, a.button:hover {
            background: var(--accent-hover);
        }
    </style>
</head>

<body>
    <main class="card">
        <h1>{{ __('auth.reauth.title') }}</h1>
        @if (!empty($social))
            <p class="description">{{ __('auth.reauth.description_social', ['provider' => $social]) }}</p>
            <form method="POST" action="{{ url('/reauth/social/' . rawurlencode($social)) }}">
                <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
                <input type="hidden" name="next" value="{{ $next ?? '/' }}">
                <button type="submit">{{ __('auth.reauth.social_button', ['provider' => $social]) }}</button>
            </form>
        @else
            <p class="description">{{ __('auth.reauth.description_' . ($method ?? 'password')) }}</p>
        @endif
        @if (!empty($error) && ($method ?? 'password') === 'none' && empty($social))
            <p class="error">{{ __($error) }}</p>
        @endif

        @if (($method ?? 'password') !== 'none')
            <form method="POST" action="{{ $action ?? '/admin/reauth' }}" autocomplete="off">
                <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
                <input type="hidden" name="next" value="{{ $next ?? '/admin' }}">

                @if ($method === '2fa')
                    <label for="reauth-secret">{{ __('auth.reauth.code_label') }}</label>
                    <input id="reauth-secret" type="password" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus>
                @else
                    <label for="reauth-secret">{{ __('auth.reauth.password_label') }}</label>
                    <input id="reauth-secret" type="password" name="password" autocomplete="current-password" required autofocus>
                @endif

                @if (!empty($error))
                    <p class="error">{{ __($error) }}</p>
                @endif

                <button type="submit">{{ __('auth.reauth.submit') }}</button>
            </form>
        @endif
    </main>
</body>

</html>
