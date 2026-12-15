<?php

declare(strict_types = 1);

// An update copies files one at a time: until the shell arrives, answer plainly instead of failing on the require.
if (!is_file(__DIR__ . '/service-page.php')) {
    http_response_code(503);
    header('Retry-After: 5');
    exit('The site is being updated. Reload the page in a few seconds.');
}

// Loaded here, not at crash time: the emergency page must not touch the disk.
require_once __DIR__ . '/service-page.php';

if (!function_exists('flute_register_fatal_handler')) {
    function flute_early_detect_debug(string $basePath): bool
    {
        $configFile = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

        if (!is_file($configFile)) {
            return false;
        }

        $config = @include $configFile;

        if (!is_array($config)) {
            return false;
        }

        if (!empty($config['development_mode'])) {
            return true;
        }

        if (empty($config['debug'])) {
            return false;
        }

        $debugIps = $config['debug_ips'] ?? [];

        if (!empty($debugIps)) {
            // REMOTE_ADDR only: trusted proxies are unknown this early and forwarded headers are spoofable.
            // Behind a proxy this fails closed; the main pipeline's is_debug() honours trusted proxies.
            return is_array($debugIps) && in_array($_SERVER['REMOTE_ADDR'] ?? '', $debugIps, true);
        }

        return true;
    }

    function flute_crash_report(array $payload): void
    {
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__) . DIRECTORY_SEPARATOR;
        $configFile = rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

        if (!is_file($configFile)) {
            return;
        }

        $config = @include $configFile;

        if (!is_array($config) || empty($config['share'])) {
            return;
        }

        $rateLimitDir =
            rtrim($basePath, "\\/") . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'crash-reports';

        if (!is_dir($rateLimitDir)) {
            @mkdir($rateLimitDir, 0o755, true);
        }

        if (is_dir($rateLimitDir)) {
            $fp = $payload['fingerprint'] ?? md5(( $payload['file'] ?? '' ) . ':' . ( $payload['line'] ?? 0 ));
            $fpFile = $rateLimitDir . DIRECTORY_SEPARATOR . 'crash_' . $fp;

            if (is_file($fpFile) && ( time() - (int) filemtime($fpFile) ) < 300) {
                return;
            }

            $hourlyFile = $rateLimitDir . DIRECTORY_SEPARATOR . 'crash_hourly_count';
            $data = null;

            if (is_file($hourlyFile)) {
                $data = @json_decode((string) @file_get_contents($hourlyFile), true);

                if (is_array($data) && ( $data['hour'] ?? '' ) === date('YmdH') && ( $data['count'] ?? 0 ) >= 10) {
                    return;
                }
            }

            @touch($fpFile);
            $hData = is_array($data) && ( $data['hour'] ?? '' ) === date('YmdH')
                ? ['hour' => date('YmdH'), 'count' => ( $data['count'] ?? 0 ) + 1]
                : ['hour' => date('YmdH'), 'count' => 1];
            @file_put_contents($hourlyFile, json_encode($hData));
        }

        if (class_exists(\Flute\Core\Services\CrashReportService::class, false)) {
            return;
        }

        $platform = @include dirname($configFile) . DIRECTORY_SEPARATOR . 'platform.php';
        $base = rtrim((string) ( is_array($platform) ? $platform['api_base_url'] ?? '' : '' ), '/');
        $body = json_encode(['reports' => [$payload]]);

        if (
            $body === false
            || strlen($body) > ( 256 * 1024 )
            || preg_match('~^(https://|http://(127\.0\.0\.1|localhost|\[::1\])(:|/|$))~i', $base) !== 1
            || !function_exists('curl_init')
        ) {
            return;
        }

        $ch = curl_init($base . '/v2/crash-reports');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: Flute-CMS/unknown'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        @curl_exec($ch);
    }

    function flute_build_crash_payload(
        string $class,
        string $message,
        string $file,
        int $line,
        int $code = 0,
        array $trace = [],
    ): array {
        $basePath = defined('BASE_PATH') ? rtrim(BASE_PATH, "\\/") . '/' : '';
        $sensitivePattern = '/(password|secret|token|key|auth|cookie|session|credential|dsn|api_key|authorization)[\s]*[=:]\s*[^\s,;]+/i';
        $message = (string) preg_replace($sensitivePattern, '$1=[REDACTED]', $message);

        $relFile = $file;
        if ($basePath !== '') {
            $normBase = str_replace('\\', '/', $basePath);
            $normFile = str_replace('\\', '/', $file);
            if (str_starts_with($normFile, $normBase)) {
                $relFile = substr($normFile, strlen($normBase));
            }
        }

        $cleanTrace = [];
        foreach (array_slice($trace, 0, 15) as $frame) {
            $tf = str_replace('\\', '/', $frame['file'] ?? '');
            if ($basePath !== '' && $tf !== '') {
                $bp = str_replace('\\', '/', $basePath);
                if (str_starts_with($tf, $bp)) {
                    $tf = substr($tf, strlen($bp));
                }
            }
            $cleanTrace[] = [
                'file' => $tf,
                'line' => $frame['line'] ?? 0,
                'class' => $frame['class'] ?? null,
                'function' => $frame['function'] ?? null,
            ];
        }

        return [
            'exception_class' => $class,
            'message' => $message,
            'code' => $code,
            'file' => $relFile,
            'line' => $line,
            'trace' => $cleanTrace,
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'cms_version' => defined('Flute\Core\App::VERSION') ? \Flute\Core\App::VERSION : 'unknown',
            'modules' => [],
            'themes' => [],
            'url_path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/',
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'fingerprint' => md5($class . ':' . $file . ':' . $line),
            'timestamp' => date('c'),
            'source' => 'fatal',
        ];
    }

    function flute_register_fatal_handler(): void
    {
        $GLOBALS['__flute_reserved_memory'] = str_repeat('x', 32768);

        if (!defined('FLUTE_DEBUG') && defined('BASE_PATH')) {
            define('FLUTE_DEBUG', flute_early_detect_debug(BASE_PATH));
        }

        register_shutdown_function(static function (): void {
            $GLOBALS['__flute_reserved_memory'] = null;

            $error = error_get_last();

            if ($error === null) {
                flute_set_aside_unread_module();

                return;
            }

            if (!( $error['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ) )) {
                return;
            }

            if ($error['type'] === E_CORE_ERROR) {
                flute_set_aside_damaged_module($error['message']);
            }

            if (preg_match('/^Allowed memory size of (\d+) bytes exhausted/', $error['message'], $m)) {
                @ini_set('memory_limit', (string) ( (int) $m[1] + ( 5 * 1024 * 1024 ) ));
            }

            if (class_exists(\Flute\Core\Services\CrashReportService::class, false)) {
                if (class_exists(\Flute\Core\Support\ExceptionReporter::class)) {
                    \Flute\Core\Support\ExceptionReporter::reportFatal($error);
                }

                \Flute\Core\Services\CrashReportService::captureFatal($error);
            } else {
                flute_crash_report(flute_build_crash_payload(
                    'FatalError',
                    $error['message'],
                    $error['file'],
                    $error['line'],
                    $error['type'],
                ));
            }

            if (headers_sent()) {
                return;
            }

            if (php_sapi_name() === 'cli') {
                fwrite(STDERR, "\n[FATAL] {$error['message']} in {$error['file']}:{$error['line']}\n");

                return;
            }

            // Its own fatal handler answers, debug page or plain 500, by the visitor of this request.
            if (!empty($GLOBALS['__flute_symfony_error_handler_registered'])) {
                return;
            }

            $isDebug = defined('FLUTE_DEBUG') && FLUTE_DEBUG;

            flute_render_emergency_page(
                500,
                $isDebug ? $error['message'] : 'Internal Server Error',
                $isDebug ? $error['file'] : null,
                $isDebug ? $error['line'] : null,
            );
        });

        $previousExceptionHandler = set_exception_handler(null);
        restore_exception_handler();

        set_exception_handler(static function (\Throwable $e) use ($previousExceptionHandler): void {
            if (class_exists(\Flute\Core\Support\ExceptionReporter::class)) {
                \Flute\Core\Support\ExceptionReporter::report($e, 'uncaught');
            } elseif (class_exists(\Flute\Core\Services\CrashReportService::class, false)) {
                \Flute\Core\Services\CrashReportService::capture($e, ['source' => 'uncaught']);
            } else {
                flute_crash_report(flute_build_crash_payload(
                    get_class($e),
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine(),
                    (int) $e->getCode(),
                    $e->getTrace(),
                ));
            }

            if ($previousExceptionHandler !== null) {
                $previousExceptionHandler($e);

                return;
            }

            if (php_sapi_name() === 'cli') {
                fwrite(
                    STDERR,
                    "\n[UNCAUGHT] " . get_class($e) . ": {$e->getMessage()} in {$e->getFile()}:{$e->getLine()}\n",
                );
                exit(1);
            }

            if (headers_sent()) {
                return;
            }

            $isDebug = defined('FLUTE_DEBUG') && FLUTE_DEBUG;

            flute_render_emergency_page(
                500,
                $isDebug ? $e->getMessage() : 'Internal Server Error',
                $isDebug ? $e->getFile() : null,
                $isDebug ? $e->getLine() : null,
            );

            exit(1);
        });
    }

    /**
     * The Loader ends the request on a damaged encoded file before any code can catch it. The module is marked, so
     * the next request leaves it off and cron downloads it again: the site stays up without it.
     */
    function flute_set_aside_damaged_module(string $message): void
    {
        $pattern = '~(?:encoded|license) file(?:\s|<b>)*([^<\n]+?/app/Modules/\w+)/~';
        if (!defined('BASE_PATH') || preg_match($pattern, str_replace('\\', '/', $message), $m) !== 1) {
            return;
        }
        $marker = $m[1] . '/.flute-ioncube';
        $inside = realpath(dirname($m[1])) === realpath(BASE_PATH . 'app/Modules');
        $built = $inside ? json_decode((string) @file_get_contents($marker), true) : null;
        if (is_array($built)) {
            @file_put_contents($marker, json_encode(['damaged' => true] + $built), LOCK_EX);
            // What is known of the packages is kept until the directory's mtime changes.
            @touch(dirname($m[1]));
        }
    }

    /**
     * A byte before `<?php` (an editor's BOM) makes the Loader pass an encoded file by: its own stub then exits with
     * "is corrupted" and no PHP error, so only the last included file tells which module it was.
     */
    function flute_set_aside_unread_module(): void
    {
        $files = get_included_files();
        $last = str_replace('\\', '/', (string) end($files));
        if (!str_contains($last, '/app/Modules/')) {
            return;
        }
        $head = (string) @file_get_contents($last, false, null, 0, 1024);
        if (!str_starts_with($head, '<?php') && str_contains($head, "extension_loaded('ionCube Loader')")) {
            flute_set_aside_damaged_module('encoded file ' . $last);
        }
    }

    function flute_render_emergency_page(int $code, string $message, ?string $file = null, ?int $line = null): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code($code);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');

        $isDebug = defined('FLUTE_DEBUG') && FLUTE_DEBUG;
        $detail = '';

        if ($isDebug) {
            $where = $file !== null ? "\n" . $file . ':' . $line : '';
            $detail = '<pre class="trace">' . flute_service_breakable($message . $where) . '</pre>';
        }

        $t = 'flute_service_text';

        echo flute_service_page($t('fatal_title', ['code' => $code]), <<<HTML
            <p class="numeral" aria-hidden="true">{$code}</p>
            <h1>{$t('fatal_h1')}</h1>
            <p class="lead">{$t('fatal_lead')}</p>
            {$detail}
            <div class="actions">
                <a class="btn" href="">{$t('retry')}</a>
                <a class="btn btn--quiet" href="/">{$t('home')}</a>
            </div>
            HTML);
    }
}
