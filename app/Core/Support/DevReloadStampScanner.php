<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

/**
 * Dev-only mtime stamp scanner for the live-reload endpoint. Framework-free, so bootstrap/dev-reload-gate.php can answer before the container boots.
 */
final class DevReloadStampScanner
{
    // `public`/`storage` hold GENERATED artifacts (compiled CSS cache, view cache):
    // scanning them would let a recompile self-bump the style stamp into a reload loop.
    // `dist`/`build` are module front-end build outputs — sources, not outputs, drive reloads.
    // `tests`/`Tests`/`docs`/IDE — never edited during a hot-reload session and bulk up the walk.
    private const SKIP_DIRS = [
        'node_modules',
        'vendor',
        '.git',
        'cache',
        'cached',
        'public',
        'storage',
        'dist',
        'build',
        'tests',
        'Tests',
        'docs',
        'logs',
        'tmp',
        'temp',
        '.idea',
        '.vscode',
        '.cache',
    ];

    /**
     * `.blade.php` is handled separately (by suffix, not extension).
     */
    private const EXT_BUCKET = [
        'scss' => 'style',
        'css' => 'style',
        'js' => 'script',
        'mjs' => 'script',
        // Plain .php sits in `markup`, not `script`: the morph re-fetches the CURRENT url, so
        // the edited controller/service/provider runs server-side anyway and only the DOM is
        // replaced — page state survives. `script` is reserved for classic .js, which cannot be
        // re-executed without double-binding every listener.
        'php' => 'markup',
    ];

    /**
     * Cross-request cache TTL (ms); tabs polling on the same tick share one walk instead of each doing their own.
     */
    private const STAMP_CACHE_TTL_MS = 200;

    /**
     * @return array{0:int,1:int,2:int,3:string,4:string,5:string}
     *         [styleMtime, markupMtime, scriptMtime, styleFile, markupFile, scriptFile]
     */
    public static function scan(): array
    {
        $cached = self::readSharedCache();
        if ($cached !== null) {
            return $cached;
        }

        /** @var array{0:int,1:int,2:int,3:string,4:string,5:string} $stamps */
        $stamps = [0, 0, 0, '', '', ''];

        foreach (self::roots() as $root) {
            if (is_dir($root)) {
                self::walk($root, strlen(BASE_PATH), $stamps);
            }
        }

        self::writeSharedCache($stamps);

        return $stamps;
    }

    /**
     * Depth-first, in directory order, so an mtime tie names the same file; one stat per entry is ~40% cheaper.
     * @param array{0:int,1:int,2:int,3:string,4:string,5:string} $stamps
     */
    private static function walk(string $dir, int $baseLen, array &$stamps): void
    {
        foreach (@scandir($dir, SCANDIR_SORT_NONE) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $name;

            if (is_dir($path)) {
                if (!\in_array($name, self::SKIP_DIRS, true)) {
                    self::walk($path, $baseLen, $stamps);
                }

                continue;
            }

            // .blade.php is presentation of the current URL → morph-refresh.
            if (str_ends_with($name, '.blade.php')) {
                $bucket = 'markup';
            } else {
                $dot = strrpos($name, '.');
                $bucket = $dot === false ? null : self::EXT_BUCKET[strtolower(substr($name, $dot + 1))] ?? null;
            }

            if ($bucket === null || !is_file($path)) {
                continue;
            }

            $mtime = (int) filemtime($path);

            if ($bucket === 'style' && $mtime > $stamps[0]) {
                $stamps[0] = $mtime;
                $stamps[3] = self::relativePath($path, $baseLen);
            } elseif ($bucket === 'markup' && $mtime > $stamps[1]) {
                $stamps[1] = $mtime;
                $stamps[4] = self::relativePath($path, $baseLen);
            } elseif ($bucket === 'script' && $mtime > $stamps[2]) {
                $stamps[2] = $mtime;
                $stamps[5] = self::relativePath($path, $baseLen);
            }
        }
    }

    /**
     * Build an editor deep-link for the given BASE_PATH-relative file.
     *
     * FLUTE_DEV_EDITOR picks the scheme; FLUTE_DEV_HOST_BASE maps a Docker bind-mount path to the host path.
     */
    public static function editorUri(string $relPath): string
    {
        if ($relPath === '') {
            return '';
        }

        $hostBase = (string) ( getenv('FLUTE_DEV_HOST_BASE') ?: '' );
        if ($hostBase === '') {
            $hostBase = BASE_PATH;
        }
        $hostBase = rtrim(str_replace('\\', '/', $hostBase), '/') . '/';
        $abs = $hostBase . ltrim($relPath, '/');

        $editor = strtolower((string) ( getenv('FLUTE_DEV_EDITOR') ?: 'vscode' ));

        return match ($editor) {
            'vscode' => 'vscode://file' . $abs,
            'cursor' => 'cursor://file' . $abs,
            'windsurf' => 'windsurf://file' . $abs,
            'subl', 'sublime' => 'subl://open?url=file://' . rawurlencode($abs),
            'phpstorm' => 'phpstorm://open?file=' . rawurlencode($abs),
            'idea' => 'idea://open?file=' . rawurlencode($abs),
            default => '',
        };
    }

    private static ?bool $heldSlot = null;

    /** @var resource|null kept open so the slot stays locked until the request ends */
    private static $slotHandle = null;

    /**
     * Answers carry absolute paths of the project and hold a request for seconds: a visitor from the public
     * internet gets nothing even when development mode was left on. Loopback, private networks and `debug_ips` do.
     *
     * @param array<array-key, mixed> $debugIps
     */
    public static function clientAllowed(string $ip, array $debugIps): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if (in_array($ip, $debugIps, true)) {
            return true;
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * The built-in `php -S` server is single-worker by default: a held long-poll would block every page, so it falls back to interval polling.
     */
    public static function longPollSupported(): bool
    {
        if (\PHP_SAPI !== 'cli-server') {
            return true;
        }

        if (self::$heldSlot === null) {
            self::$slotHandle = self::claimSlot((int) getenv('PHP_CLI_SERVER_WORKERS') - 2);
            self::$heldSlot = self::$slotHandle !== null;
        }

        return self::$heldSlot;
    }

    /**
     * A held request occupies a built-in-server worker, so only `workers - 2` of them may
     * hold at once: every further tab polls by interval and page requests keep two workers.
     */
    /** @return resource|null */
    private static function claimSlot(int $slots)
    {
        for ($i = 0; $i < $slots; $i++) {
            $handle = @fopen(sys_get_temp_dir() . '/flute-dev-reload-' . md5(__DIR__) . '-' . $i . '.lock', 'c');
            if ($handle !== false && flock($handle, LOCK_EX | LOCK_NB)) {
                return $handle;
            }
        }

        return null;
    }

    /**
     * Source roots watched for changes; they are mutually non-nested, so no dedupe pass is needed.
     * @return array<int, string>
     */
    private static function roots(): array
    {
        return [
            BASE_PATH . 'app' . DIRECTORY_SEPARATOR . 'Themes',
            BASE_PATH
                . 'app'
                . DIRECTORY_SEPARATOR
                . 'Core'
                . DIRECTORY_SEPARATOR
                . 'Template'
                . DIRECTORY_SEPARATOR
                . 'Resources',
            BASE_PATH . 'app' . DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR . 'Modules',
            BASE_PATH . 'app' . DIRECTORY_SEPARATOR . 'Modules',
        ];
    }

    private static function relativePath(string $abs, int $basePathLen): string
    {
        $norm = str_replace('\\', '/', $abs);
        $base = str_replace('\\', '/', BASE_PATH);
        if (str_starts_with($norm, $base)) {
            return substr($norm, $basePathLen);
        }

        return $norm;
    }

    private static function sharedCachePath(): string
    {
        return sys_get_temp_dir() . '/flute_hr_stamp_' . md5(BASE_PATH) . '.json';
    }

    /**
     * Previous scan output if still inside the TTL. Best-effort: any error or schema mismatch falls through to a fresh walk.
     * Freshness uses a millisecond timestamp in the payload: filemtime() is second-granular and would make the TTL jittery.
     *
     * @return array{0:int,1:int,2:int,3:string,4:string,5:string}|null
     */
    private static function readSharedCache(): ?array
    {
        $path = self::sharedCachePath();
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if (!\is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (
            !\is_array($decoded)
            || !isset($decoded['ts'], $decoded['v'], $decoded['sv'])
            || $decoded['sv'] !== 2
            || !\is_int($decoded['ts'])
            || !\is_array($decoded['v'])
            || !isset(
                $decoded['v'][0],
                $decoded['v'][1],
                $decoded['v'][2],
                $decoded['v'][3],
                $decoded['v'][4],
                $decoded['v'][5],
            )
            || !\is_int($decoded['v'][0])
            || !\is_int($decoded['v'][1])
            || !\is_int($decoded['v'][2])
            || !\is_string($decoded['v'][3])
            || !\is_string($decoded['v'][4])
            || !\is_string($decoded['v'][5])
        ) {
            return null;
        }

        $ageMs = (int) ( microtime(true) * 1000 ) - $decoded['ts'];
        if ($ageMs > self::STAMP_CACHE_TTL_MS || $ageMs < 0) {
            return null;
        }

        return [
            $decoded['v'][0],
            $decoded['v'][1],
            $decoded['v'][2],
            $decoded['v'][3],
            $decoded['v'][4],
            $decoded['v'][5],
        ];
    }

    /**
     * @param array{0:int,1:int,2:int,3:string,4:string,5:string} $stamps
     */
    private static function writeSharedCache(array $stamps): void
    {
        $path = self::sharedCachePath();
        $payload = json_encode([
            'sv' => 2,
            'ts' => (int) ( microtime(true) * 1000 ),
            'v' => $stamps,
        ]);
        if ($payload === false) {
            return;
        }

        // Atomic-ish write via tmp + rename so a concurrent reader never sees a half-written file.
        $tmp = $path . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
            return;
        }

        if (!@rename($tmp, $path)) {
            @unlink($tmp);
        }
    }
}
