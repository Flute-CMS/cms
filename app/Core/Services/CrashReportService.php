<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\App;
use Flute\Core\Exceptions\ForcedRedirectException;
use Flute\Core\Exceptions\RequestValidateException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Services\CrashReporting\CrashEnvironmentCollector;
use Flute\Core\Services\CrashReporting\CrashLocalStore;
use Flute\Core\Services\CrashReporting\CrashPaths;
use Flute\Core\Services\CrashReporting\CrashPayloadBuilder;
use Flute\Core\Services\CrashReporting\CrashRateLimiter;
use Flute\Core\Services\CrashReporting\SensitiveDataScrubber;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class CrashReportService
{
    private const IGNORED_EXCEPTIONS = [
        ResourceNotFoundException::class,
        MethodNotAllowedException::class,
        ForcedRedirectException::class,
        TooManyRequestsException::class,
        RequestValidateException::class,
    ];

    private const LOCAL_ONLY_MESSAGE_PATTERNS = [
        '/Failed to save cache/i',
        '/No space left on device/i',
        '/could not be opened in append mode/i',
        '/Writing to the log file failed/i',
        '/Permission denied/i',
        '/Operation not permitted/i',
        '/Cannot rename .*storage/i',
        '/vendor directory is not writable/i',
        '/composer\.(json|lock) is not writable/i',
        '/SQLSTATE\[[^\]]+\] \[(2002|1040|1045|1698)\]/i',
        '/php_network_getaddresses/i',
        '/Connection refused/i',
        '/Too many connections/i',
        '/Access denied for user/i',
        '/Unable to reach verification service/i',
        '/cURL error 28/i',
        '/Resolving timed out/i',
        '/FLUTE_LICENSE_ERROR/i',
        '/Missing download token/i',
        '/Module .* wasn\'t found in the FileSystem/i',
        '/No hint path defined for/i',
        '/View directory does not exist/i',
        '/Routes .* wasn\'t found/i',
        '/The component parameter is missing the component name or action/i',
        '/Channel not found/i',
        '/Забагато запитів/i',
    ];

    private const MAX_REPORTS = 10;

    private const MAX_BYTES = 256 * 1024;

    private static array $buffer = [];
    private static bool $shutdownRegistered = false;
    private static ?array $configCache = null;

    private static ?SensitiveDataScrubber $scrubber = null;
    private static ?CrashEnvironmentCollector $environment = null;
    private static ?CrashPayloadBuilder $payloadBuilder = null;
    private static ?CrashRateLimiter $rateLimiter = null;

    public static function capture(\Throwable $e, array $context = []): void
    {
        try {
            if (!self::isReportable($e, $context)) {
                return;
            }

            $source = (string) ( $context['source'] ?? 'unknown' );
            $fingerprint = self::fingerprint($e, $source);
            $payload = self::buildPayload($e, $context, $fingerprint);

            // Built-in local aggregation — always on, independent of the remote
            // 'share' flag, so the admin Diagnostics report works with zero config.
            CrashLocalStore::record($payload, $fingerprint);

            // Remote egress to the platform stays opt-in (app.share), skips
            // local-only infra messages, and is rate-limited.
            $config = self::loadConfig();

            if (empty($config['share']) || self::isLocalOnlyMessage($e->getMessage())) {
                return;
            }

            if (!self::rateLimiter()->checkRateLimit($fingerprint)) {
                return;
            }

            self::$buffer[] = $payload;
            self::ensureShutdown();
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }
    }

    public static function captureFatal(array $error): void
    {
        try {
            $fatalFile = (string) ( $error['file'] ?? '' );
            $fatalLine = (int) ( $error['line'] ?? 0 );
            $fingerprint = md5('FatalError:' . $fatalFile . ':' . $fatalLine);

            $environment = self::environment();
            $payload = [
                'exception_class' => 'FatalError',
                'message' => self::scrubber()->scrubString((string) ( $error['message'] ?? 'Unknown fatal error' )),
                'code' => $error['type'] ?? 0,
                'file' => CrashPaths::relativePath($fatalFile),
                'line' => $fatalLine,
                'trace' => [],
                'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
                'cms_version' => CrashPaths::getCmsVersion(),
                'modules' => $environment->getModulesList(),
                'themes' => $environment->getThemesList(),
                'url_path' => CrashPaths::safeUrlPath(),
                'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
                'fingerprint' => $fingerprint,
                'timestamp' => date('c'),
                'source' => 'fatal',
                'environment' => $environment->collectEnvironment(),
                'request' => $environment->collectSafeRequestInfo(),
            ];

            $snippet = self::payloadBuilder()->extractCodeSnippet($fatalFile, $fatalLine);
            if ($snippet !== null) {
                $payload['code_snippet'] = $snippet;
            }

            // Local aggregation first — always on, independent of app.share.
            CrashLocalStore::record($payload, $fingerprint);

            $config = self::loadConfig();

            if (empty($config['share']) || self::isLocalOnlyMessage((string) ( $error['message'] ?? '' ))) {
                return;
            }

            if (!self::rateLimiter()->checkRateLimit($fingerprint)) {
                return;
            }

            self::sendDirect([$payload], $config);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }
    }

    private static function isReportable(\Throwable $e, array $context = []): bool
    {
        if (( $context['crash_report'] ?? null ) === false) {
            return false;
        }

        foreach (self::IGNORED_EXCEPTIONS as $class) {
            if ($e instanceof $class) {
                return false;
            }
        }

        if (method_exists($e, 'getStatusCode') && is_int($e->getStatusCode()) && $e->getStatusCode() < 500) {
            return false;
        }

        return true;
    }

    private static function isLocalOnlyMessage(string $message): bool
    {
        foreach (self::LOCAL_ONLY_MESSAGE_PATTERNS as $pattern) {
            if (preg_match($pattern, $message)) {
                return true;
            }
        }

        return false;
    }

    private static function fingerprint(\Throwable $e, string $source = ''): string
    {
        return md5(get_class($e) . ':' . $e->getFile() . ':' . $e->getLine() . ':' . $source);
    }

    private static function buildPayload(\Throwable $e, array $context, string $fingerprint): array
    {
        return self::payloadBuilder()->buildPayload($e, $context, $fingerprint);
    }

    private static function ensureShutdown(): void
    {
        if (self::$shutdownRegistered) {
            return;
        }

        self::$shutdownRegistered = true;

        register_shutdown_function(static function (): void {
            self::flush();
        });
    }

    public static function flush(): void
    {
        if (empty(self::$buffer)) {
            return;
        }

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        $config = self::loadConfig();
        $reports = self::$buffer;
        self::$buffer = [];

        self::sendDirect($reports, $config);
    }

    /** Sent once and without auth: a fatal may come before the site can sign anything, and no answer is worth a retry. */
    private static function sendDirect(array $reports, array $config): void
    {
        $base = rtrim((string) ( $config['api_base_url'] ?? '' ), '/');
        $body = self::batch($reports);

        if ($body === null || !PlatformClient::isSecureUrl($base)) {
            return;
        }

        try {
            OutboundHttp::client('crash-reports', ['connect_timeout' => 3, 'timeout' => 5])->post($base
            . '/v2/crash-reports', [
                'body' => $body,
                'allow_redirects' => false,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'Flute-CMS/' . CrashPaths::getCmsVersion(),
                ],
            ]);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }
    }

    /** The request body; a report that does not fit the platform's limits is dropped, null when none does. */
    private static function batch(array $reports): ?string
    {
        $fitting = [];
        $bytes = strlen('{"reports":[]}');

        foreach ($reports as $report) {
            $json = json_encode($report, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            if ($json === false || count($fitting) >= self::MAX_REPORTS) {
                continue;
            }
            if (( $bytes + strlen($json) + 1 ) <= self::MAX_BYTES) {
                $fitting[] = $json;
                $bytes += strlen($json) + 1;
            }
        }

        return $fitting === [] ? null : '{"reports":[' . implode(',', $fitting) . ']}';
    }

    private static function loadConfig(): array
    {
        if (self::$configCache !== null) {
            return self::$configCache;
        }

        try {
            $app = App::getInstance();
            if ($app->has(ConfigurationService::class)) {
                /** @var ConfigurationService $cfg */
                $cfg = $app->get(ConfigurationService::class);
                self::$configCache = [
                    'share' => (bool) $cfg->get('app.share', false),
                    'api_base_url' => (string) $cfg->get('platform.api_base_url', 'https://api.flute-cms.com'),
                ];

                return self::$configCache;
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }

        $configFile = CrashPaths::resolveBasePath() . '/config/app.php';

        if (!is_file($configFile)) {
            return self::$configCache = ['share' => false];
        }

        $config = @include $configFile;

        if (!is_array($config)) {
            return self::$configCache = ['share' => false];
        }

        $platform = @include dirname($configFile) . '/platform.php';

        return self::$configCache = [
            'share' => !empty($config['share']),
            'api_base_url' => is_array($platform) ? $platform['api_base_url'] ?? '' : '',
        ];
    }

    private static function scrubber(): SensitiveDataScrubber
    {
        return self::$scrubber ??= new SensitiveDataScrubber();
    }

    private static function environment(): CrashEnvironmentCollector
    {
        return self::$environment ??= new CrashEnvironmentCollector();
    }

    private static function payloadBuilder(): CrashPayloadBuilder
    {
        return self::$payloadBuilder ??= new CrashPayloadBuilder(self::scrubber(), self::environment());
    }

    private static function rateLimiter(): CrashRateLimiter
    {
        return self::$rateLimiter ??= new CrashRateLimiter();
    }
}
