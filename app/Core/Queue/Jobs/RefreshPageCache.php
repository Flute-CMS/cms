<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Core\App;
use Flute\Core\Kernel\PageCacheFiles;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Queue\QueueService;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

final class RefreshPageCache implements JobInterface
{
    /** @var array{key: ?string, expires: ?int, warmed: bool}|null */
    private static ?array $refreshing = null;

    public static function schedule(string $key, int $expires, FluteRequest $request): bool
    {
        if (self::$refreshing !== null || ( $expires + PageCacheStore::TTL ) <= time()) {
            return false;
        }

        try {
            $queue = app(QueueService::class);
            if (
                !$queue->hasBackgroundConsumer()
                || !function_exists('proc_open')
                || ( new PhpExecutableFinder() )->find(false) === false
            ) {
                return false;
            }

            $queueKey = 'page_cache.refresh.' . $key;
            $queue->pushBackgroundOnce(self::class, $queueKey, [$queueKey], static fn(): array => [
                'key' => $key,
                'expires' => $expires,
                'uri' => $request->getSchemeAndHttpHost() . $request->getBaseUrl() . $request->getPathInfo(),
                'query' => PageCacheStore::untracked($request),
                'script' => rtrim($request->getBasePath(), '/') . '/index.php',
                'cookies' => array_intersect_key($request->cookies->all(), ['theme' => true, 'current_lang' => true]),
                'language' => $request->headers->get('Accept-Language', ''),
                'agent' => $request->headers->get('User-Agent', ''),
            ]);

            return true;
        } catch (Throwable $e) {
            logs()->warning('Could not enqueue page cache refresh', ['exception' => $e]);

            return false;
        }
    }

    public function handle(array $payload): void
    {
        $key = $payload['key'] ?? null;
        $expires = $payload['expires'] ?? null;
        if (!is_string($key) || preg_match('/^[a-f0-9]{64}$/D', $key) !== 1 || !is_int($expires)) {
            return;
        }

        if (PageCacheStore::frontExpires($key) !== $expires) {
            return;
        }

        self::runRender($payload);
    }

    public static function isRendering(): bool
    {
        return self::$refreshing !== null;
    }

    public static function needsGuestChecks(): bool
    {
        return self::$refreshing['warmed'] ?? false;
    }

    public static function warmHome(): bool
    {
        if (
            !filter_var(config('app.is_performance'), FILTER_VALIDATE_BOOLEAN)
            || is_development()
            || config('app.maintenance_mode')
        ) {
            return false;
        }

        $url = rtrim((string) config('app.url'), '/');
        $parts = parse_url($url);
        if (
            $parts === false
            || !in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            || !isset($parts['host'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || isset($parts['user'])
        ) {
            return false;
        }

        return self::runRender([
            'uri' => $url . '/',
            'query' => [],
            'cookies' => [],
            'language' => '',
            'agent' => '',
            'script' => ( $parts['path'] ?? '' ) . '/index.php',
            'generation' => PageCacheStore::generation(),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private static function runRender(array $payload): bool
    {
        $php = ( new PhpExecutableFinder() )->find(false);
        if ($php === false) {
            return false;
        }

        // Cron can drain jobs inside a web request. The render needs its own container, session and SWR queue.
        $process = new Process([$php, '-r', <<<'CODE'
                function is_cli(): bool { return false; }
                require 'vendor/autoload.php';
                exit(\Flute\Core\Queue\Jobs\RefreshPageCache::render(
                    json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR),
                ) ? 0 : 2);
                CODE], BASE_PATH, input: json_encode($payload, JSON_THROW_ON_ERROR));
        $exit = $process->run();
        // The console PHP of a hosting may lack an extension or the memory: visitors still render the page themselves.
        if ($exit !== 0 && $exit !== 2) {
            logs()->warning('The page cache was not refreshed in the background', [
                'php' => $php,
                'exit' => $exit,
                'output' => mb_substr(trim($process->getErrorOutput() ?: $process->getOutput()), -500),
            ]);

            return false;
        }

        return $exit === 0;
    }

    /** @param array<string, mixed> $payload */
    public static function render(array $payload): bool
    {
        $key = $payload['key'] ?? null;
        $expires = $payload['expires'] ?? null;
        $generation = $payload['generation'] ?? null;
        $warm = is_string($generation);
        if (!is_string($payload['uri'] ?? null) || !$warm && ( !is_string($key) || !is_int($expires) )) {
            return false;
        }

        $request = FluteRequest::create(
            $payload['uri'],
            parameters: (array) $payload['query'],
            cookies: (array) $payload['cookies'],
            server: [
                'HTTP_ACCEPT_LANGUAGE' => (string) $payload['language'],
                'HTTP_USER_AGENT' => (string) $payload['agent'],
                'SCRIPT_NAME' => (string) $payload['script'],
                'SCRIPT_FILENAME' => 'public/index.php',
            ],
        );
        $_SERVER = array_replace($_SERVER, $request->server->all());
        $_GET = $request->query->all();
        $_COOKIE = $request->cookies->all();

        self::$refreshing = [
            'key' => !$warm && is_string($key) ? $key : null,
            'expires' => !$warm && is_int($expires) ? $expires : null,
            'warmed' => false,
        ];
        $app = require 'bootstrap/app.php';
        if (!$app instanceof App || !$app->isBooted()) {
            return false;
        }

        $currentKey = ( new PageCacheStore() )->frontKey(request());
        if (
            $currentKey === null
            || ( $warm ? PageCacheStore::generation() !== $generation : !self::canStore($currentKey) )
        ) {
            return false;
        }

        self::$refreshing['key'] = $currentKey;
        self::$refreshing['warmed'] = $warm || ( PageCacheFiles::read($currentKey)['warmed'] ?? false ) === true;

        $app->run();

        $updated = PageCacheStore::frontExpires($currentKey);

        return $updated !== null && $updated > time() && $updated !== $expires;
    }

    public static function canStore(?string $key): bool
    {
        return (
            self::$refreshing === null
            || $key !== null
            && $key === self::$refreshing['key']
            && (
                self::$refreshing['expires'] === null
                || PageCacheStore::frontExpires($key) === self::$refreshing['expires']
            )
        );
    }
}
