<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Flute\Core\Cache\Contracts\CacheInterface;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Resilience\CircuitBreaker;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Update\Package\OwnedPaths;
use GuzzleHttp\Client;
use Throwable;

/**
 * Files a module package leaves on the platform (`module.json` `package.remote`): the build lists them with their
 * hashes in the module's LIST file, and the site fetches one into storage the first time it is asked for.
 * A module folder that still holds the file (a checkout) is always read first.
 */
final class ModuleRemoteFiles
{
    public const LIST = 'remote-files.json';

    public const SERVICE = 'platform_files';

    /** The module's catalog page: built into the list so the signature covers it, never fetched by a site. */
    public const MARKET = 'market/';

    private const MISS = 'module-files.miss.';

    private const MISS_TTL = 600;

    public function __construct(
        private readonly ?Client $http = null,
        private readonly ?string $baseUrl = null,
        private readonly ?string $modules = null,
        private readonly ?string $storage = null,
        private readonly ?CacheInterface $cache = null,
    ) {
    }

    /** Local path of the file, fetching it from the platform when the package left it out; null when it is not there. */
    public function path(string $module, string $relative): ?string
    {
        if (!self::isName($module) || !OwnedPaths::isSafe($relative)) {
            return null;
        }

        $own = $this->moduleDir($module) . '/' . $relative;
        if (is_file($own)) {
            return $own;
        }

        $list = $this->list($module);
        $entry = $list['files'][$relative] ?? null;
        if ($list === null || $entry === null) {
            return null;
        }

        $stored = $this->storedPath($module, $entry['sha256']);

        return is_file($stored) || $this->fetch($list, $module, $relative) ? $stored : null;
    }

    /**
     * Same-origin address of a file the module lists under `package.remote`: visitors never reach the platform, so
     * the page needs no CSP exception and works where the platform's domain is blocked. Null while the file is
     * missing and the platform has just failed to give it: the page leaves it out instead of showing a broken one.
     */
    public function url(string $module, string $relative): ?string
    {
        if (!self::isName($module) || !OwnedPaths::isSafe($relative)) {
            return null;
        }

        $own = $this->moduleDir($module) . '/' . $relative;
        $sha = $this->list($module)['files'][$relative]['sha256'] ?? null;
        if (!is_file($own) && ( $sha === null || !is_file($this->storedPath($module, $sha)) && $this->failing($sha) )) {
            return null;
        }

        return (
            url('module-files/' . $module . '/' . $relative)
            . '?v='
            . ( $sha !== null ? substr($sha, 0, 12) : (string) filemtime($own) )
        );
    }

    /** Whether a visitor may ask for this path: a module that declares it under `package.remote`. */
    public function isServed(string $module, string $relative): bool
    {
        if (!self::isName($module) || !OwnedPaths::isSafe($relative)) {
            return false;
        }

        $descriptor = json_decode((string) @file_get_contents($this->moduleDir($module) . '/module.json'), true);
        $globs = $descriptor['package']['remote'] ?? [];

        foreach (is_array($globs) ? $globs : [] as $glob) {
            if (is_string($glob) && fnmatch($glob, $relative, FNM_PATHNAME)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{module: string, path: string, size: int}> listed files that are neither in the module nor fetched */
    public function missing(): array
    {
        $missing = [];
        foreach (glob($this->modulesDir() . '/*/' . self::LIST) ?: [] as $file) {
            $module = basename(dirname($file));
            foreach ($this->list($module)['files'] ?? [] as $path => $entry) {
                if (
                    !str_starts_with($path, self::MARKET)
                    && !is_file($this->moduleDir($module) . '/' . $path)
                    && !is_file($this->storedPath($module, $entry['sha256']))
                ) {
                    $missing[] = ['module' => $module, 'path' => $path, 'size' => $entry['size']];
                }
            }
        }

        return $missing;
    }

    /** @return int how many of the missing files are still missing after one attempt each */
    public function fetchMissing(): int
    {
        // An admin asking now gets a real attempt, not the cooldown left by a visitor's failed one.
        OutboundHttp::global()->getBreaker()?->success(self::SERVICE);
        $left = 0;
        foreach ($this->missing() as $file) {
            $left += $this->path($file['module'], $file['path']) === null ? 1 : 0;
        }

        return $left;
    }

    /**
     * @return ?array{slug: string, version: string, files: array<string, array{sha256: string, size: int}>}
     */
    private function list(string $module): ?array
    {
        if (!self::isName($module)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($this->moduleDir($module) . '/' . self::LIST), true);
        if (
            !is_array($data)
            || !is_string($data['slug'] ?? null)
            || !is_string($data['version'] ?? null)
            || !is_array($data['files'] ?? null)
        ) {
            return null;
        }

        $files = [];
        foreach ($data['files'] as $path => $entry) {
            $sha = $entry['sha256'] ?? null;
            if (is_string($sha) && preg_match('/^[0-9a-f]{64}$/', $sha) === 1 && is_int($entry['size'] ?? null)) {
                $files[(string) $path] = ['sha256' => $sha, 'size' => $entry['size']];
            }
        }

        return ['slug' => $data['slug'], 'version' => $data['version'], 'files' => $files];
    }

    /**
     * One short attempt: the circuit breaker of SERVICE turns every later call into an instant miss for its cooldown,
     * so a platform that is down costs one connect timeout, not one per file.
     *
     * @param array{slug: string, version: string, files: array<string, array{sha256: string, size: int}>} $list
     */
    private function fetch(array $list, string $module, string $relative): bool
    {
        $entry = $list['files'][$relative];
        $stored = $this->storedPath($module, $entry['sha256']);
        $base = rtrim($this->baseUrl ?? (string) config('platform.api_base_url', 'https://api.flute-cms.com'), '/');
        if (!PlatformClient::isSecureUrl($base) || !preg_match('/^[a-z][a-z0-9_]*$/', $list['slug'])) {
            return false;
        }

        $dir = dirname($stored);
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            return false;
        }

        $lock = @fopen($stored . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return false;
        }

        $part = $stored . '.part';

        try {
            if (is_file($stored)) {
                return true;
            }

            $response = ( $this->http ?? OutboundHttp::client(self::SERVICE) )->request(
                'GET',
                $base
                . '/v2/packages/'
                . $list['slug']
                . '/'
                . rawurlencode($list['version'])
                . '/files/'
                . $entry['sha256'],
                // A platform that accepts the connection and then stalls is dropped after 5 s without a byte.
                [
                    'sink' => $part,
                    'http_errors' => false,
                    'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 5],
                ],
            );

            if ($response->getStatusCode() !== 200) {
                logs('modules')->warning("Remote file {$module}/{$relative} is not on the platform", [
                    'status' => $response->getStatusCode(),
                ]);
                ( $this->cache ?? cache() )->set(self::MISS . $entry['sha256'], true, self::MISS_TTL);

                return false;
            }

            if (@filesize($part) !== $entry['size'] || hash_file('sha256', $part) !== $entry['sha256']) {
                logs('modules')->error(
                    "Remote file {$module}/{$relative} came with other contents than the package lists",
                );
                ( $this->cache ?? cache() )->set(self::MISS . $entry['sha256'], true, self::MISS_TTL);

                return false;
            }

            return rename($part, $stored);
        } catch (Throwable $e) {
            logs('modules')->warning("Remote file {$module}/{$relative} could not be fetched: " . $e->getMessage());

            return false;
        } finally {
            @unlink($part);
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink($stored . '.lock');
        }
    }

    private function failing(string $sha): bool
    {
        return (
            ( $this->cache ?? cache() )->has(self::MISS . $sha)
            || OutboundHttp::global()->getBreaker()?->state(self::SERVICE) === CircuitBreaker::STATE_OPEN
        );
    }

    private function storedPath(string $module, string $sha): string
    {
        return ( $this->storage ?? path('storage/app/module-files') ) . '/' . $module . '/' . $sha;
    }

    private function moduleDir(string $module): string
    {
        return $this->modulesDir() . '/' . $module;
    }

    private function modulesDir(): string
    {
        return $this->modules ?? path('app/Modules');
    }

    private static function isName(string $module): bool
    {
        return preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $module) === 1;
    }
}
