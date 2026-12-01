<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Resilience\PublicHost;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Git-repository source of a cosmetic pack ({repo, branch, path}): fetches the branch archive over https only, behind the SSRF guard; copies raster images only (never SVG), with magic bytes checked and names sanitized.
 */
final class CosmeticPackSource
{
    private ClientInterface $client;

    public function __construct(?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client(['handler' => HandlerStack::create(PublicHost::transport())]);
    }

    // ponytail: a full effects set with every layer is ~1.3 GB; split packs into repos if this grows.
    public const MAX_ARCHIVE_BYTES = 2 * 1024 * 1024 * 1024;

    public const MAX_FILE_BYTES = 15 * 1024 * 1024;

    public const MANIFEST = 'effect.json';

    private const MAX_MANIFEST_BYTES = 64 * 1024;

    /** The largest archive at a slow but live connection. */
    private const DOWNLOAD_SECONDS = 3600;

    /** Slower than this for STALLED_SECONDS in a row counts as a stalled transfer. */
    private const STALLED_BYTES_PER_SECOND = 1024;

    private const STALLED_SECONDS = 120;

    /** Raster only: SVG served from the app origin is script-capable, so downloads never take it. */
    private const EXT = ['png', 'webp', 'gif', 'apng', 'jpg', 'jpeg'];

    /** Detected type (magic bytes) => the extension the file is saved with. */
    private const MIME_EXT = [
        'image/png' => 'png',
        'image/apng' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/jpeg' => 'jpg',
    ];

    private const REF = '/^[A-Za-z0-9._\/-]{1,120}$/';

    /**
     * Validate and normalize a source. Throws on anything that is not a public
     * https repository URL with a safe branch/path.
     *
     * @param array{repo?: mixed, branch?: mixed, path?: mixed} $source
     *
     * @return array{repo: string, branch: string, path: string}
     */
    public static function normalize(array $source): array
    {
        $repo = rtrim(trim((string) ( $source['repo'] ?? '' )), '/');
        $repo = (string) preg_replace('/\.git$/', '', $repo);
        $branch = trim((string) ( $source['branch'] ?? '' )) ?: 'main';
        $path = trim(trim((string) ( $source['path'] ?? '' )), '/');

        $parts = parse_url($repo);
        if (
            $parts === false
            || strtolower((string) ( $parts['scheme'] ?? '' )) !== 'https'
            || ( $parts['host'] ?? '' ) === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || !preg_match('#^/[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)+$#', (string) ( $parts['path'] ?? '' ))
        ) {
            throw new RuntimeException(__('admin-cosmetics.source.invalid_repo'));
        }

        foreach ([$branch, $path] as $ref) {
            if ($ref !== '' && ( !preg_match(self::REF, $ref) || str_contains($ref, '..') )) {
                throw new RuntimeException(__('admin-cosmetics.source.invalid_ref'));
            }
        }

        return ['repo' => $repo, 'branch' => $branch, 'path' => $path];
    }

    /** Branch archive (.zip) URL for the repository host. */
    public static function archiveUrl(array $source): string
    {
        $s = self::normalize($source);
        $host = strtolower((string) parse_url($s['repo'], PHP_URL_HOST));
        $repoPath = (string) parse_url($s['repo'], PHP_URL_PATH);
        $branch = implode('/', array_map('rawurlencode', explode('/', $s['branch'])));

        if ($host === 'github.com' || $host === 'www.github.com') {
            return 'https://codeload.github.com' . $repoPath . '/zip/refs/heads/' . $branch;
        }

        if ($host === 'gitlab.com' || str_starts_with($host, 'gitlab.')) {
            return $s['repo'] . '/-/archive/' . $branch . '/' . basename($repoPath) . '.zip';
        }

        return $s['repo'] . '/archive/' . $branch . '.zip';
    }

    /**
     * Archive request for the source: the public archive URL, or — with an access
     * token — the host's API archive endpoint plus its auth header. The token only
     * ever travels in a header, never in the URL.
     *
     * @return array{url: string, headers: array<string, string>}
     */
    public static function archiveRequest(array $source, ?string $token = null): array
    {
        $token = trim((string) $token);
        if ($token === '') {
            return ['url' => self::archiveUrl($source), 'headers' => []];
        }
        if (preg_match('/[\r\n]/', $token)) {
            throw new RuntimeException(__('admin-cosmetics.source.invalid_token'));
        }

        $s = self::normalize($source);
        $host = strtolower((string) parse_url($s['repo'], PHP_URL_HOST));
        $repoPath = trim((string) parse_url($s['repo'], PHP_URL_PATH), '/');
        $ref = rawurlencode($s['branch']);

        if ($host === 'github.com' || $host === 'www.github.com') {
            return [
                'url' => 'https://api.github.com/repos/' . $repoPath . '/zipball/' . $ref,
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/vnd.github+json'],
            ];
        }

        if ($host === 'gitlab.com' || str_starts_with($host, 'gitlab.')) {
            return [
                'url' =>
                    'https://'
                        . $host
                        . '/api/v4/projects/'
                        . rawurlencode($repoPath)
                        . '/repository/archive.zip?sha='
                        . $ref,
                'headers' => ['PRIVATE-TOKEN' => $token],
            ];
        }

        return [
            'url' => 'https://' . $host . '/api/v1/repos/' . $repoPath . '/archive/' . $ref . '.zip',
            'headers' => ['Authorization' => 'token ' . $token],
        ];
    }

    /**
     * SSRF guard: https, resolvable, public address only.
     *
     * @return string|null CURLOPT_RESOLVE entry pinning the checked address; null for an IP literal
     */
    public static function assertPublicHttps(string $url): ?string
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' || $host === '') {
            throw new RuntimeException(__('admin-cosmetics.source.invalid_repo'));
        }

        $ips = PublicHost::resolve($host);
        if ($ips === null) {
            $resolves = filter_var($host, FILTER_VALIDATE_IP) !== false || ( gethostbynamel($host) ?: [] ) !== [];

            throw new RuntimeException(__(
                $resolves ? 'admin-cosmetics.source.private_address' : 'admin-cosmetics.source.unresolvable',
            ));
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $port = (int) ( parse_url($url, PHP_URL_PORT) ?? 443 );
        $ip = str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0];

        return $host . ':' . $port . ':' . $ip;
    }

    /**
     * Download the archive and copy its images under `path` into $absDir. A pack with no repository has nothing to
     * pull: its folder is left as it is.
     *
     * @return array{copied: int, kept: int, failed: list<string>}
     */
    public function sync(array $source, string $absDir, ?string $token = null): array
    {
        if (trim((string) ( $source['repo'] ?? '' )) === '') {
            return ['copied' => 0, 'kept' => 0, 'failed' => []];
        }

        $request = self::archiveRequest($source, $token);
        // ponytail: synchronous in the admin request; move to the queue if packs outgrow a request.
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'flute-pack-');
        if ($tmp === false) {
            throw new RuntimeException('Cannot create a temp file.');
        }

        try {
            $this->download($request['url'], $request['headers'], $tmp);

            return $this->extract($tmp, self::normalize($source)['path'], $absDir);
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Copy images found under `$path` (relative to the archive's top folder)
     * into $absDir. Public for tests.
     *
     * @return array{copied: int, kept: int, failed: list<string>}
     */
    public function extract(string $zipPath, string $path, string $absDir): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException(__('admin-cosmetics.source.bad_archive'));
        }

        if (!is_dir($absDir) && !@mkdir($absDir, 0o775, true) && !is_dir($absDir)) {
            $zip->close();

            throw new RuntimeException('Cannot create directory: ' . $absDir);
        }

        $prefix = $path === '' ? '' : $path . '/';
        $out = ['copied' => 0, 'kept' => 0, 'failed' => []];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $entry = $stat['name'];
            // Archives wrap everything in one "<repo>-<branch>/" folder.
            $slash = strpos($entry, '/');
            $inner = $slash === false ? $entry : substr($entry, $slash + 1);

            if ($inner === '' || str_ends_with($inner, '/') || !str_starts_with($inner, $prefix)) {
                continue;
            }
            // One level of sub-folders (layered effects: <slug>/<n>.png + <slug>/effect.json).
            $rel = substr($inner, strlen($prefix));
            $parts = explode('/', $rel);
            if (count($parts) > 2 || count($parts) === 2 && !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $parts[0])) {
                continue;
            }
            $dir = count($parts) === 2 ? $absDir . '/' . $parts[0] : $absDir;
            $base = end($parts);

            if ($base === self::MANIFEST && count($parts) === 2) {
                if (!$this->copyManifest($zip, $i, $stat['size'], $dir)) {
                    $out['failed'][] = $rel . ' (bad manifest)';
                }

                continue;
            }

            if (!in_array(strtolower(pathinfo($base, PATHINFO_EXTENSION)), self::EXT, true)) {
                continue;
            }

            $stem = trim((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($base, PATHINFO_FILENAME)), '-');
            // Not `?:` — layer files are named "0.png", and "0" is falsy.
            if ($stem === '') {
                $stem = 'file';
            }
            if ($this->existing($dir, $stem)) {
                $out['kept']++;

                continue;
            }

            if ($stat['size'] > self::MAX_FILE_BYTES) {
                $out['failed'][] = $rel . ' (too large)';

                continue;
            }

            $bytes = $zip->getFromIndex($i);
            $ext = is_string($bytes) ? $this->rasterExt($bytes) : null;
            if ($ext === null) {
                $out['failed'][] = $rel . ' (not an image)';

                continue;
            }

            if (!is_dir($dir)) {
                @mkdir($dir, 0o775, true);
            }
            file_put_contents($dir . '/' . $stem . '.' . $ext, $bytes);
            $out['copied']++;
        }

        $zip->close();

        return $out;
    }

    /**
     * Per-effect layer manifest: small, valid JSON object, always rewritten so a
     * repo update of timings reaches existing installs.
     */
    private function copyManifest(ZipArchive $zip, int $i, int $size, string $dir): bool
    {
        $json = $size <= self::MAX_MANIFEST_BYTES ? $zip->getFromIndex($i) : false;
        if (!is_string($json) || !is_array(json_decode($json, true))) {
            return false;
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }
        file_put_contents($dir . '/' . self::MANIFEST, $json);

        return true;
    }

    /** Extension for a raster image detected by magic bytes, null for anything else. */
    private function rasterExt(string $bytes): ?string
    {
        return self::MIME_EXT[( new \finfo(FILEINFO_MIME_TYPE) )->buffer($bytes)] ?? null;
    }

    private function existing(string $absDir, string $stem): bool
    {
        foreach (array_unique(self::MIME_EXT) as $ext) {
            if (is_file($absDir . '/' . $stem . '.' . $ext)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stream the archive to $sink, following redirects by hand so every hop passes
     * the SSRF guard and auth headers are dropped once the host changes (GitHub's
     * API answers with a redirect to codeload). A large archive may take many minutes,
     * so the ceiling is generous, but a transfer that stalls aborts.
     *
     * @param array<string, string> $auth
     */
    public function download(string $url, array $auth, string $sink): void
    {
        $origin = strtolower((string) parse_url($url, PHP_URL_HOST));
        $until = microtime(true) + self::DOWNLOAD_SECONDS;

        try {
            for ($hop = 0; $hop <= 5; $hop++) {
                // Pinned to the checked address: a second lookup by curl could answer with an internal one.
                $pin = self::assertPublicHttps($url);
                $sameHost = strtolower((string) parse_url($url, PHP_URL_HOST)) === $origin;

                $response = $this->client->request('GET', $url, [
                    'curl' => defined('CURLOPT_RESOLVE')
                        ? [
                            \CURLOPT_LOW_SPEED_LIMIT => self::STALLED_BYTES_PER_SECOND,
                            \CURLOPT_LOW_SPEED_TIME => self::STALLED_SECONDS,
                        ] + ( $pin === null ? [] : [\CURLOPT_RESOLVE => [$pin]] )
                        : [],
                    'sink' => $sink,
                    'timeout' => max(1.0, $until - microtime(true)),
                    'connect_timeout' => 15,
                    'allow_redirects' => false,
                    'headers' => ['User-Agent' => 'Flute-CMS-CosmeticPacks'] + ( $sameHost ? $auth : [] ),
                    'progress' => static function (int $total, int $done): void {
                        if ($total > self::MAX_ARCHIVE_BYTES || $done > self::MAX_ARCHIVE_BYTES) {
                            throw new RuntimeException(__('admin-cosmetics.source.too_large'));
                        }
                    },
                ]);

                $status = $response->getStatusCode();
                if ($status < 300 || $status >= 400) {
                    return;
                }

                $location = $response->getHeaderLine('Location');
                if ($location === '') {
                    break;
                }
                $url = (string) \GuzzleHttp\Psr7\UriResolver::resolve(
                    new \GuzzleHttp\Psr7\Uri($url),
                    new \GuzzleHttp\Psr7\Uri($location),
                );
            }
        } catch (Throwable $e) {
            throw new RuntimeException(
                __('admin-cosmetics.source.download_failed', ['%error%' => strtok($e->getMessage(), "\n")]),
                0,
                $e,
            );
        }

        throw new RuntimeException(__('admin-cosmetics.source.download_failed', ['%error%' => 'too many redirects']));
    }
}
