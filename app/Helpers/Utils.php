<?php

use Carbon\Carbon;
use Carbon\CarbonInterval;
use Flute\Core\Markdown\Parser;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\UrlSupport;
use Flute\Core\Validator\FluteValidator;
use Nette\Utils\Validators;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (!function_exists('tap')) {
    /**
     * @template T
     * @param T $value
     * @return T
     */
    function tap(mixed $value, callable $callback): mixed
    {
        $callback($value);

        return $value;
    }
}

if (!function_exists('url')) {
    /**
     * Generate a URL for the given path.
     *
     * @param string $path The path to generate the URL for.
     *
     * @return UrlSupport The generated URL.
     */
    function url(?string $path = null, array $params = [])
    {
        if (!class_exists(UrlSupport::class, false)) {
            require_once BASE_PATH . 'app/Core/Support/UrlSupport.php';
        }

        return new UrlSupport($path, $params);
    }
}

if (!function_exists('is_url')) {
    function is_url(mixed $value): bool
    {
        return Validators::isUrl($value);
    }
}

if (!function_exists('path')) {
    function path(string $path = ''): string
    {
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/');
        $path = ltrim(str_replace('\\', '/', $path), '/');

        return $path === '' ? $base : $base . '/' . $path;
    }
}

if (!function_exists('cms_path')) {
    function cms_path(string $path = '', bool $fullPath = false): string
    {
        return $fullPath ? path('app/Core/Modules/' . $path) : 'app/Core/Modules/' . $path;
    }
}

if (!function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/');
        $path = ltrim(str_replace('\\', '/', $path), '/');

        return $path === '' ? $base . '/storage' : $base . '/storage/' . $path;
    }
}

if (!function_exists('public_path')) {
    function public_path(string $path = ''): string
    {
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/');
        $path = ltrim(str_replace('\\', '/', $path), '/');

        return $path === '' ? $base . '/public' : $base . '/public/' . $path;
    }
}

if (!function_exists('module_path')) {
    function module_path(string $module, string $path = ''): string
    {
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/');
        $module = trim(str_replace('\\', '/', $module), '/');
        $path = ltrim(str_replace('\\', '/', $path), '/');

        $full = $base . '/app/Modules/' . $module;

        return $path === '' ? $full : $full . '/' . $path;
    }
}

if (!function_exists('tt')) {
    function tt(string $path = ''): string
    {
        $pathTheme = str_replace('.blade.php', '', app()->getTheme() . '/' . ltrim($path, '/'));
        $pathTheme = (string) $pathTheme;

        return str_contains($pathTheme, 'app/Themes/') ? $pathTheme : sprintf('Themes/%s', $pathTheme);
    }
}

if (!function_exists('mm')) {
    function mm(string $module, string $path = ''): string
    {
        $pathTheme = $module . '/' . ltrim($path, '/');

        return str_contains($pathTheme, 'app/Modules/') ? $pathTheme : sprintf('Modules/%s', $pathTheme);
    }
}

if (!function_exists('asset')) {
    function asset(string|Stringable|null $path): string
    {
        if ($path === null || $path === '') {
            return '';
        }

        return template()->getAsset((string) $path);
    }
}

if (!function_exists('is_builder_frame')) {
    /**
     * Compatibility shim: installed modules still call this from boot, and an undefined function would abort their registration.
     */
    function is_builder_frame(): bool
    {
        return false;
    }
}

if (!function_exists('is_installed')) {
    function is_installed(): bool
    {
        return app(InstallerConfig::class)->isInstalled();
    }
}

if (!function_exists('is_debug')) {
    function is_debug(): bool
    {
        static $cached = null;
        static $asked = null;

        // The answer depends on the visitor's address: a worker asks again for each request it serves.
        if ($asked !== ( $_SERVER['FLUTE_REQUEST_START'] ?? null )) {
            $asked = $_SERVER['FLUTE_REQUEST_START'] ?? null;
            $cached = null;
        }

        if ($cached !== null) {
            return $cached;
        }

        if (is_cli()) {
            return $cached = true;
        }

        if (is_development()) {
            return $cached = true;
        }

        // Read per call, not the value bound at boot: a worker outlives a settings save.
        // The address list narrows debug mode down; it never turns it on by itself.
        if (!filter_var(config('app.debug'), FILTER_VALIDATE_BOOLEAN)) {
            return $cached = false;
        }

        $debugIps = config('app.debug_ips');

        if (empty($debugIps)) {
            return $cached = true;
        }

        return $cached = is_array($debugIps) && in_array(request()->ip(), $debugIps, true);
    }
}

if (!function_exists('is_development')) {
    function is_development(): bool
    {
        return filter_var(config('app.development_mode'), FILTER_VALIDATE_BOOLEAN) === true;
    }
}

if (!function_exists('is_performance')) {
    function is_performance(): bool
    {
        static $cached = null;
        static $asked = null;

        if ($asked !== ( $_SERVER['FLUTE_REQUEST_START'] ?? null )) {
            $asked = $_SERVER['FLUTE_REQUEST_START'] ?? null;
            $cached = null;
        }

        if ($cached !== null) {
            return $cached;
        }

        if (is_debug() || is_development()) {
            return $cached = false;
        }

        return $cached = filter_var(config('app.is_performance'), FILTER_VALIDATE_BOOLEAN) === true;
    }
}

if (!function_exists('is_admin_path')) {
    function is_admin_path(): bool
    {
        return (
            \Flute\Core\Enums\BootContext::fromPath(request()->getPathInfo()) === \Flute\Core\Enums\BootContext::Admin
        );
    }
}

if (!function_exists('abort_unless')) {
    /**
     * Throws HttpException when the condition is FALSE.
     */
    function abort_unless(bool $condition, int $code = 403, string $message = ''): void
    {
        if (!$condition) {
            throw new HttpException($code, $message);
        }
    }
}

if (!function_exists('abort_if')) {
    /**
     * Throws HttpException when the condition is TRUE.
     */
    function abort_if(bool $condition, int $code = 403, string $message = ''): void
    {
        if ($condition) {
            throw new HttpException($code, $message);
        }
    }
}

if (!function_exists('getallheaders')) {
    function getallheaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
            }
        }

        return $headers;
    }
}

if (!function_exists('tip_active')) {
    /** @deprecated Unused by the engine; kept for third-party modules. */
    function tip_active(string $key): bool
    {
        $permission = config("tips_complete.{$key}.permission");

        return (
            (bool) config('app.tips') === true
            && is_string($permission)
            && config("tips_complete.{$key}.completed") === false
            && user()->can($permission)
        );
    }
}

if (!function_exists('now')) {
    function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8', false);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return app(CsrfTokenService::class)->getToken();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): void
    {
        echo "<input name='x-csrf-token' type='hidden' value='" . csrf_token() . "' />";
    }
}

if (!function_exists('table_lang')) {
    /** @deprecated Unused by the engine; kept for third-party modules. */
    function table_lang(): string
    {
        $locales = [
            'en' => 'en-GB',
            'de' => 'de-DE',
            'fr' => 'fr-FR',
            'es' => 'es-ES',
        ];

        $lang = app()->getLang();

        return $locales[$lang] ?? $lang;
    }
}

if (!function_exists('sq')) {
    /**
     * @deprecated Use ServerQueryService instead
     */
    function sq(string $ip, int $port, int $timeout = 3, string $mod = 'source'): \Flute\Core\ServerQuery\QueryResult
    {
        return app(\Flute\Core\ServerQuery\ServerQueryService::class)->queryRaw($ip, $port, $mod, $timeout);
    }
}

if (!function_exists('markdown')) {
    function markdown(): Parser
    {
        return app(Parser::class);
    }
}

if (!function_exists('default_date_format')) {
    function default_date_format(bool $short = false): string
    {
        switch (app()->getLang()) {
            case 'ru':
                return $short ? 'd.m.Y' : 'd.m.Y H:i:s';
            case 'en':
                return $short ? 'm/d/Y' : 'm/d/Y h:i:s A';
            case 'es':
                return $short ? 'd/m/Y' : 'd/m/Y H:i:s';
            case 'fr':
                return $short ? 'd/m/Y' : 'd/m/Y H:i:s';
            case 'zh':
                return $short ? 'Y-m-d' : 'Y-m-d H:i:s';
            default:
                return $short ? 'd.m.Y' : 'd.m.Y H:i:s';
        }
    }
}

if (!function_exists('validator')) {
    function validator(): FluteValidator
    {
        return new FluteValidator();
    }
}

if (!function_exists('carbon')) {
    function carbon(\DateTimeInterface|string|int|null $time = null): Carbon
    {
        $locale = translation()->getLocale();

        // Our i18n uses "br" for Brazilian Portuguese, but Carbon treats "br" as Breton.
        // Map to a Carbon-compatible locale to avoid output like "3 miz 'zo".
        if ($locale === 'br') {
            $locale = 'pt_BR';
        }

        Carbon::setLocale($locale);
        CarbonInterval::setLocale($locale);

        // A moment read from the database comes in its storage zone (UTC): shown, it is the site's clock.
        return match (true) {
            $time instanceof \DateTimeInterface => Carbon::instance($time)->setTimezone(date_default_timezone_get()),
            is_int($time) => Carbon::createFromTimestamp($time, date_default_timezone_get()),
            default => Carbon::parse($time),
        };
    }
}

if (!function_exists('html_attributes')) {
    function html_attributes(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $key => $value) {
            $html .= ' ' . htmlspecialchars((string) $key) . '="' . htmlspecialchars((string) ( $value ?? '' )) . '"';
        }

        return $html;
    }
}

if (!function_exists('is_cli')) {
    function is_cli(): bool
    {
        return php_sapi_name() === 'cli' || defined('STDIN');
    }
}

if (!function_exists('ioncube_loaded')) {
    function ioncube_loaded(): bool
    {
        return \Flute\Core\Update\Package\PackageRuntime::loaderLoaded();
    }
}

if (!function_exists('ioncube_version')) {
    function ioncube_version(): ?string
    {
        return \Flute\Core\Update\Package\PackageRuntime::loaderVersion();
    }
}

if (PHP_VERSION_ID < 80400 && !function_exists('mb_ucfirst')) {
    function mb_ucfirst(string $str, ?string $encoding = null): string
    {
        if ($encoding === null) {
            $encoding = mb_internal_encoding();
        }

        return mb_strtoupper(mb_substr($str, 0, 1, $encoding), $encoding) . mb_substr($str, 1, null, $encoding);
    }
}

if (!function_exists('format_bytes')) {
    /** "259,97 КБ": a size in the admin's language, with its decimal mark and unit names. */
    function format_bytes(int|float $bytes, int $precision = 2): string
    {
        $units = ['b', 'kb', 'mb', 'gb', 'tb'];
        $bytes = max((float) $bytes, 0.0);
        $pow = min((int) floor(( $bytes > 0 ? log($bytes) : 0 ) / log(1024)), count($units) - 1);
        $value = round($bytes / ( 1024 ** $pow ), $precision);

        $fmt = class_exists(NumberFormatter::class)
            ? new NumberFormatter(app()->getLang(), NumberFormatter::DECIMAL)
            : null;
        $fmt?->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $precision);
        $number = $fmt !== null ? (string) $fmt->format($value) : (string) $value;

        return __('def.bytes.' . $units[$pow], ['n' => $number]);
    }
}

if (!function_exists('format_amount')) {
    /** "1 000,00": a money amount in the reader's language, with a fixed number of decimals. */
    function format_amount(int|float $amount, int $places = 2): string
    {
        if (!class_exists(NumberFormatter::class)) {
            return number_format((float) $amount, $places, '.', ' ');
        }

        $fmt = new NumberFormatter(app()->getLang(), NumberFormatter::DECIMAL);
        $fmt->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $places);
        $fmt->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $places);

        return (string) $fmt->format((float) $amount);
    }
}

if (!function_exists('format_balance')) {
    /** "1 500.00 FC": a balance amount with the site's currency sign, written the same on every admin screen. */
    function format_balance(int|float $amount): string
    {
        return trim(number_format((float) $amount, 2, '.', ' ') . ' ' . (string) config('lk.currency_view', ''));
    }
}
