<?php

declare(strict_types = 1);

namespace Flute\Core\Runtime;

/**
 * After a restart signal every idle worker is stale and refuses one request before it leaves. These throwaway
 * requests take those refusals, so a visitor, a webhook or a game server meets a fresh worker instead.
 * A fresh worker answers the probe 204 without running the application. Both answers carry {@see marker()}, so a
 * server that is not this site's worker pool never counts as swept.
 */
final class WorkerSweep
{
    public const HEADER = 'X-Flute-Restart-Probe';

    /** The listener the workers serve, e.g. `http://127.0.0.1:8088`; set by `flute serve` or the deployment. */
    public const LISTEN_ENV = 'FLUTE_WORKER_LISTEN';

    private const PROBES = 16;

    private const ROUNDS = 4;

    // A stale idle worker answers in a millisecond. Until one answer proves the target, every target together
    // gets this much: with a single worker the probes queue behind the saving one and are dropped instead.
    private const TIMEOUT_MS = 250;

    private static bool $warned = false;

    /** @var array{0: int, 1: int, 2: int} answers proved by the marker, refusals among them, probes left unanswered */
    private static array $last = [0, 0, 0];

    /** Sweeps the configured listener, else the site address; null when neither proved to be this pool. */
    public static function sweep(string $siteUrl, string $generationFile, int $timeoutMs = self::TIMEOUT_MS): ?int
    {
        $deadline = hrtime(true) + ( $timeoutMs * 1_000_000 );
        $unanswered = 0;
        $tried = [];

        foreach (self::targets($siteUrl) as [$url, $insecure]) {
            $remaining = intdiv($deadline - hrtime(true), 1_000_000);
            if ($remaining <= 0) {
                break;
            }
            $tried[] = $url;
            $taken = self::run($url, $generationFile, $insecure, $remaining, $timeoutMs);
            if ($taken !== null) {
                return $taken;
            }
            $unanswered += self::$last[2];
        }

        self::warn($tried, $unanswered);

        return null;
    }

    /** @return list<array{0: string, 1: bool}> the URL and whether its certificate may go unchecked */
    public static function targets(string $siteUrl): array
    {
        $targets = [];
        $listen = (string) getenv(self::LISTEN_ENV);
        if (preg_match('~^(https?)://([^/@\s?#]+)/?$~i', $listen, $m) === 1) {
            $host = strtolower((string) preg_replace('~:\d+$~', '', $m[2]));
            $loopback =
                in_array($host, ['localhost', '[::1]'], true)
                || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($host, '127.');
            $targets[] = [rtrim($listen, '/') . '/', $loopback];
        }
        if (preg_match('~^https?://[^/@\s?#]+(?:/|$)~i', $siteUrl) === 1) {
            $targets[] = [rtrim($siteUrl, '/') . '/', false];
        }

        return $targets;
    }

    /** A value both a fresh and a stale worker derive from the generation they read; it says nothing secret. */
    public static function marker(string $generation): string
    {
        return substr(hash('sha256', 'flute-worker-sweep|' . $generation), 0, 24);
    }

    /** @return null|int refusals taken; null when no answer proved the target is this site's worker pool */
    public static function run(
        string $url,
        string $generationFile,
        bool $insecure = false,
        int $firstTimeoutMs = self::TIMEOUT_MS,
        int $roundTimeoutMs = self::TIMEOUT_MS,
    ): ?int {
        self::$last = [0, 0, 0];
        if (!function_exists('curl_multi_init')) {
            return null;
        }

        $taken = 0;
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $expected = self::marker((string) @file_get_contents($generationFile));
            self::$last = self::round($url, $expected, $insecure, $round === 0 ? $firstTimeoutMs : $roundTimeoutMs);
            [$proved, $refused] = self::$last;
            if ($proved === 0) {
                return $round === 0 ? null : $taken;
            }
            $taken += $refused;
            if ($refused === 0) {
                break;
            }
        }

        return $taken;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function round(string $url, string $expected, bool $insecure, int $timeoutMs): array
    {
        $multi = curl_multi_init();
        $handles = [];
        for ($i = 0; $i < self::PROBES; $i++) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_NOBODY => true,
                CURLOPT_HEADER => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT_MS => $timeoutMs,
                CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
                CURLOPT_HTTPHEADER => [self::HEADER . ': 1'],
            ]);
            if ($insecure) {
                // The loopback listener's certificate is issued for the site's name, not for the loopback address.
                curl_setopt_array($handle, [CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);
            }
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }

        do {
            $status = curl_multi_exec($multi, $running);
            if ($running > 0) {
                curl_multi_select($multi, 0.05);
            }
        } while ($running > 0 && $status === CURLM_OK);

        $proved = 0;
        $refused = 0;
        $unanswered = 0;
        foreach ($handles as $handle) {
            $code = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $head = (string) curl_multi_getcontent($handle);
            $marked = preg_match('~\r?\n' . self::HEADER . ':\s*' . $expected . '\s*\r?\n~i', $head) === 1;
            if ($marked && ( $code === 204 || $code === 503 )) {
                $proved++;
                if ($code === 503 && stripos($head, "\nX-Flute-Restarting: 1") !== false) {
                    $refused++;
                }
            } elseif ($code === 0 && curl_getinfo($handle, CURLINFO_CONNECT_TIME) > 0) {
                $unanswered++;
            }
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);

        return [$proved, $refused, $unanswered];
    }

    /** @param list<string> $tried */
    private static function warn(array $tried, int $unanswered): void
    {
        if (self::$warned || !function_exists('logs')) {
            return;
        }
        self::$warned = true;

        $message = match (true) {
            $tried === [] => 'Restart sweep skipped: set ' . self::LISTEN_ENV . ' or the site address',
            $unanswered > 0 => 'Restart sweep unconfirmed: the probes connected and were not answered in time',
            default => 'Restart sweep found no worker of this site at ' . implode(', ', $tried),
        };

        try {
            logs()->warning($message . '; the next requests meet the stale workers', ['tried' => $tried]);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the sweep is an optimisation; the logger failing is not news.
        }
    }
}
