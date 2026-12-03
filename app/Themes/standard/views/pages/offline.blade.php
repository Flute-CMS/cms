<!DOCTYPE html>
<html lang="{{ strtolower(app()->getLang()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('error.offline_title') }}</title>
    {{-- Precached by the service worker and shown with no network, so everything is inline:
         the theme's tokens in plain CSS. --}}
    <style>
        :root {
            --font: 'Geist', system-ui, -apple-system, 'Segoe UI', sans-serif;
            --background: #fafafa;
            --foreground: #17181a;
            --muted: #6b6f76;
            color-scheme: light dark;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --background: #0e0f10;
                --foreground: #f2f3f5;
                --muted: #8b8f96;
            }
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            place-items: center;
            padding: 2rem 1rem;
            background: var(--background);
            color: var(--foreground);
            font-family: var(--font);
            text-align: center;
            -webkit-font-smoothing: antialiased;
        }

        main { max-width: 25rem; }

        h1 {
            font-size: 1.5rem;
            font-weight: 600;
            line-height: 1.25;
            letter-spacing: -0.02em;
            text-wrap: balance;
        }

        p {
            margin-top: 0.5rem;
            color: var(--muted);
            font-size: 0.9375rem;
            line-height: 1.6;
            text-wrap: pretty;
        }

        button {
            margin-top: 1.75rem;
            height: 40px;
            padding: 0 1.125rem;
            border: 0;
            border-radius: 10px;
            background: var(--foreground);
            color: var(--background);
            font: 500 0.9375rem/1 var(--font);
            cursor: pointer;
            transition: opacity 0.15s ease, transform 0.15s ease;
        }

        button:hover { opacity: 0.88; }
        button:active { transform: scale(0.98); }
        button:focus-visible { outline: 2px solid var(--foreground); outline-offset: 2px; }
    </style>
</head>

<body>
    <main>
        <h1>{{ __('error.offline_title') }}</h1>
        <p>{{ __('error.offline_description') }}</p>
        <button type="button" id="reload">{{ __('error.offline_button') }}</button>
    </main>

    <script @nonce>
        document.getElementById('reload').addEventListener('click', () => location.reload());
        window.addEventListener('online', () => location.reload());
    </script>
</body>

</html>
