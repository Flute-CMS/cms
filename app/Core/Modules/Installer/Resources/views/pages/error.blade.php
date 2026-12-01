<!DOCTYPE html>
<html lang="{{ strtolower(app()->getLang()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $code }} — {{ __('install.title') }}</title>
    <link rel="stylesheet" href="@asset('assets/fonts/onest/onest.css')">
    @at(path('app/Core/Modules/Installer/Resources/assets/sass/installer.scss'))
</head>
<body class="installer-app installer-error">
    <main>
        <p class="installer-error__code" aria-hidden="true">{{ $code }}</p>
        <h1>{{ $message }}</h1>
        <a class="btn" href="/install">{{ __('install.error_back') }}</a>
    </main>
</body>
</html>
