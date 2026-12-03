<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

/**
 * Rows from any public JSON API (`json url=… rows=members`), fetched during a visitor's page view.
 * Guarded fetch: public hosts, pinned address, redirects re-checked. Rows are scalars only, never markup.
 */
final class JsonSource implements ComponentSource
{
    public const MAX_FETCHES = 4;

    private const MAX_BYTES = 262144;

    private const REDIRECTS = 2;

    private const CONNECT = 1;

    private const TOTAL = 3;

    private const TTL = 60;

    private const ERROR_TTL = 30;

    /** How long the last good document stands in for an endpoint that fails or is being asked. */
    private const STALE_TTL = 86400;

    private const AGENT = 'FluteCMS-Blocks/1.0 (+https://flute-cms.com)';

    /** @var \WeakMap<object, int>|null network fetches made while serving each request */
    private static ?\WeakMap $fetches = null;

    private static ?\stdClass $noRequest = null;

    /**
     * @param (callable(string, ?string, int, int): array{status: int, type: string, location: string, body: string, cut: bool})|null $wire
     *        one hop of {@see WebFetcher} (url, pin, byte cap, seconds), for tests
     */
    public function __construct(
        private readonly mixed $wire = null,
        private readonly ?object $cache = null,
    ) {
    }

    /**
     * Whether a draft document or component binds this source, so the canvas may print third-party text.
     * Unknown reads as yes.
     */
    public static function onCanvas(): bool
    {
        try {
            $drafts = [
                \Flute\Core\Modules\Studio\Revisions\PageDocuments::of(db(), 'draft'),
                app(\Flute\Core\Modules\Studio\Site\SiteLayers::class)->drafts(),
            ];

            return self::boundIn((string) json_encode($drafts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (\Throwable) {
            return true;
        }
    }

    /** A block's `source` setting or a component's default for it: `json url=…`. */
    public static function boundIn(string $json): bool
    {
        return preg_match('/"(?:source|default)":"\s*json[\s"]/', $json) === 1;
    }

    public function key(): string
    {
        return 'json';
    }

    public function label(): string
    {
        return 'Public JSON API';
    }

    public function description(): string
    {
        return (
            'rows from ANY public JSON API (https, no key). Row fields = the keys of each object in the list at `rows`, lower-case (a nested object one level down as a_b); every top-level scalar of the document is also in each row and in the block itself as root_<key>. '
            . 'Example, a Discord server widget: json url=https://discord.com/api/guilds/<server id>/widget.json rows=members → username, status, avatar_url, root_name, root_presence_count, root_instant_invite (the server owner must enable Server Widget in Discord). Check the real keys of an API before binding'
        );
    }

    public function params(): array
    {
        return [
            'url' => 'https URL of the JSON document, no spaces (required)',
            'rows' => 'dot path to the list inside the document, e.g. members or data.items; empty = the document itself (a list, or one object = one row)',
        ];
    }

    public function fields(): array
    {
        return [];
    }

    public function rows(array $params, int $limit): array
    {
        $url = trim($params['url'] ?? '');

        if (!str_starts_with(strtolower($url), 'https://')) {
            return [];
        }

        return self::project($this->document($url), trim($params['rows'] ?? ''), $limit);
    }

    /**
     * @param array<array-key, mixed> $document
     * @return list<array<string, scalar>>
     */
    public static function project(array $document, string $path, int $limit): array
    {
        $at = $document;

        foreach ($path === '' ? [] : explode('.', $path) as $step) {
            if (!is_array($at) || !array_key_exists($step, $at)) {
                return [];
            }

            $at = $at[$step];
        }

        if (!is_array($at) || $at === []) {
            return [];
        }

        $root = [];

        if ($path !== '') {
            foreach (self::flat($document, false) as $name => $value) {
                $root['root_' . $name] = $value;
            }
        }

        $out = [];

        foreach (array_slice(array_is_list($at) ? $at : [$at], 0, $limit) as $row) {
            $out[] = ( is_array($row) ? self::flat($row, true) : self::flat(['value' => $row], false) ) + $root;
        }

        return $out;
    }

    /**
     * @param array<array-key, mixed> $object
     * @return array<string, scalar> scalars under lower-case keys; null = '', true/false = '1'/''
     */
    private static function flat(array $object, bool $nested, string $prefix = ''): array
    {
        $out = [];

        foreach ($object as $name => $value) {
            $name = $prefix . trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $name)), '_');

            if (preg_match('/^[a-z][a-z0-9_]{0,60}$/', $name) !== 1) {
                continue;
            }

            if (is_array($value)) {
                $out += $nested && !array_is_list($value) ? self::flat($value, false, $name . '_') : [];
            } elseif ($value === null || is_bool($value)) {
                $out[$name] = $value === true ? '1' : '';
            } elseif (is_scalar($value)) {
                $out[$name] = $value;
            }
        }

        return $out;
    }

    /**
     * A slow or failing endpoint costs one page view per ERROR_TTL: the rest get the last good document.
     *
     * @return array<array-key, mixed> the decoded document, [] for anything that is not one
     */
    private function document(string $url): array
    {
        $key = 'studio.json_source.' . md5($url);
        $fresh = $this->kept($key);

        if (is_array($fresh)) {
            return $fresh;
        }

        $last = $this->kept($key . '.last');
        $last = is_array($last) ? $last : [];

        // ponytail: a get-then-set claim, not a lock — a few concurrent requests may still fetch, never all of them
        if ($this->kept($key . '.busy') !== null || !self::mayFetch()) {
            return $last;
        }

        $this->keep($key . '.busy', 1, self::TOTAL + 1);
        $document = $this->fetch($url);

        if ($document !== []) {
            $this->keep($key . '.last', $document, self::STALE_TTL);
        }

        $this->keep($key, $document !== [] ? $document : $last, $document !== [] ? self::TTL : self::ERROR_TTL);

        return $document !== [] ? $document : $last;
    }

    /** @mago-ignore analysis:mixed-method-access */
    private function kept(string $key): mixed
    {
        try {
            return ( $this->cache ?? ( function_exists('cache') ? cache() : null ) )?->get($key);
        } catch (\Throwable) {
            // No cache = the per-request cap is the only bound.
            return null;
        }
    }

    /** @mago-ignore analysis:mixed-method-access */
    private function keep(string $key, mixed $value, int $ttl): void
    {
        try {
            ( $this->cache ?? ( function_exists('cache') ? cache() : null ) )?->set($key, $value, $ttl);
        } catch (\Throwable) { // @mago-expect lint:no-empty-catch-clause — same
        }
    }

    /** @return array<array-key, mixed> */
    private function fetch(string $url): array
    {
        $deadline = microtime(true) + self::TOTAL;
        $hops = 0;
        $wire = $this->wire ?? self::curl(...);

        try {
            $answer = ( new WebFetcher(static function (string $url, ?string $pin, int $max) use (
                $wire,
                $deadline,
                &$hops,
            ): array {
                $left = (int) ceil($deadline - microtime(true));

                // the fetcher has checked the host; the scheme, the hop count and the deadline are stricter here
                if (++$hops > ( self::REDIRECTS + 1 ) || $left < 1 || !str_starts_with(strtolower($url), 'https://')) {
                    throw new \RuntimeException('refused');
                }

                return $wire($url, $pin, $max, $left);
            }) )->public($url, self::MAX_BYTES);

            if ($answer['status'] !== 200 || $answer['cut'] || !str_contains($answer['type'], 'json')) {
                return [];
            }

            $json = json_decode($answer['body'], true, 16);

            return is_array($json) ? $json : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /** At most MAX_FETCHES network fetches while one request is served (the request object is the scope). */
    private static function mayFetch(): bool
    {
        self::$fetches ??= new \WeakMap();
        self::$noRequest ??= new \stdClass();

        try {
            $scope = function_exists('request') ? request() : self::$noRequest;
        } catch (\Throwable) {
            $scope = self::$noRequest;
        }

        self::$fetches[$scope] = ( self::$fetches[$scope] ?? 0 ) + 1;

        return self::$fetches[$scope] <= self::MAX_FETCHES;
    }

    /** Tests only. */
    public static function forget(): void
    {
        self::$fetches = null;
    }

    /** @return array{status: int, type: string, location: string, body: string, cut: bool} */
    private static function curl(string $url, ?string $pin, int $maxBytes, int $timeout): array
    {
        $body = '';
        $cut = false;
        $headers = ['content-type' => '', 'location' => ''];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RESOLVE => $pin === null ? [] : [$pin],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => self::AGENT,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
                if (preg_match('/^(content-type|location):\s*(.+)$/i', trim($line), $m) === 1) {
                    $headers[strtolower($m[1])] = trim($m[2]);
                }

                return strlen($line);
            },
            // decoded bytes are counted, so a compressed bomb stops here too
            CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use (&$body, &$cut, $maxBytes): int {
                if (( strlen($body) + strlen($chunk) ) > $maxBytes) {
                    $cut = true;

                    return 0;
                }

                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($curl) !== false;
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if (!$ok && !$cut) {
            throw new \RuntimeException('no answer');
        }

        return [
            'status' => $status,
            'type' => $headers['content-type'],
            'location' => $headers['location'],
            'body' => $body,
            'cut' => $cut,
        ];
    }
}
