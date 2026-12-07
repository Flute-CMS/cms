<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update;

use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\SystemHealth\Checks\DomainCheck;
use Throwable;

final class InstallationGrantCache
{
    public const DIRECTORY = 'app/platform-licensing/ioncube';

    private const EARLY_INTERVAL = 300;

    /** @return array{age: int, remaining: int, urgent: bool}|null */
    public static function status(string $directory, #[\SensitiveParameter] string $token, int $now): ?array
    {
        $grant = self::read($directory, $token);
        if ($grant === null) {
            return null;
        }

        return [
            'age' => intdiv(max(0, $now - $grant['issued_at']), 3600),
            'remaining' => intdiv(max(0, $grant['grace_until'] - $now), 3600),
            'urgent' => ( $grant['grace_until'] - $now ) < 86400,
        ];
    }

    /** @param string $host the site's host ({@see DomainCheck::siteHost()}): a grant for any other domain is refused */
    public static function store(
        string $directory,
        #[\SensitiveParameter]
        string $token,
        mixed $response,
        string $host,
    ): bool {
        $path = $directory . '/' . hash('sha256', $token);
        $envelope = self::envelope($response);
        if ($envelope === null) {
            return false;
        }
        $lock = self::openLock($directory, $path);
        if ($lock === false) {
            return false;
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                return false;
            }
            $current = self::readPayload($path);
            $incoming = self::payload($envelope);
            if (!self::fitsSite($incoming, $host)) {
                return false;
            }
            if ($current !== null && $current['issued_at'] > $incoming['issued_at']) {
                return true;
            }

            return self::replace($path, $envelope);
        } finally {
            fclose($lock);
        }
    }

    /**
     * @param callable(string): array $fetch
     * @param bool $early the platform already licenses a module the grant lacks: fetch it before `refresh_at`,
     *                    though not more than once per {@see EARLY_INTERVAL} of the grant's age
     */
    public static function refreshIfDue(
        string $directory,
        #[\SensitiveParameter]
        string $token,
        callable $fetch,
        string $host,
        bool $early = false,
    ): void {
        $path = $directory . '/' . hash('sha256', $token);
        if (!self::isDue(self::readPayload($path), time(), $early, $host)) {
            return;
        }
        $lock = self::openLock($directory, $path);
        if ($lock === false) {
            return;
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return;
            }

            // These timestamps only schedule network requests; the encoded guard verifies every cache entry.
            $now = time();
            if (!self::isDue(self::readPayload($path), $now, $early, $host)) {
                return;
            }
            $raw = stream_get_contents($lock, 1024);
            $state = is_string($raw) ? json_decode($raw, true) : null;
            $next = $state['next'] ?? 0;
            if (is_int($next) && $next > $now && $next <= ( $now + 3600 )) {
                return;
            }
            $previous = $state['failures'] ?? 0;
            $failures = is_int($previous) ? max(1, min(5, $previous + 1)) : 1;
            $upper = min(3600, 300 * ( 2 ** $failures ));
            self::schedule($lock, $now + $upper - random_int(0, intdiv($upper, 2)), $failures);

            try {
                $envelope = self::envelope($fetch($token));
                $grant = $envelope === null ? null : self::payload($envelope);
                if (
                    $envelope !== null
                    && ( $grant['refresh_at'] ?? 0 ) > $now
                    && self::fitsSite($grant, $host)
                    && self::replace($path, $envelope)
                ) {
                    self::schedule($lock, 0, 0);
                } elseif ($grant !== null && !self::fitsSite($grant, $host)) {
                    // Not an outage: once app.url follows the domain, the next grant must arrive within minutes.
                    self::schedule($lock, $now + self::EARLY_INTERVAL, 0);
                    logs('platform')->warning('Installation grant for another domain not stored', [
                        'grant' => DomainCheck::normalize((string) ( $grant['domain'] ?? '' )),
                        'site' => $host,
                    ]);
                }
            } catch (PlatformException $e) {
                if (
                    $e->httpStatus() === 401
                    && in_array($e->envelopeCode(), ['auth.unauthorized', 'installation.revoked'], true)
                ) {
                    @unlink($path);
                }
            } catch (Throwable $e) {
                logs('platform')->warning('Installation grant refresh failed', ['error' => $e::class]);
            }
        } finally {
            fclose($lock);
        }
    }

    /** The revision of the licence check the platform builds packages with, as a grant response names it. */
    public static function guard(mixed $response): int
    {
        $envelope = self::envelope($response);
        $grant = $envelope === null ? null : self::payload($envelope);

        return is_int($grant['guard'] ?? null) ? $grant['guard'] : 0;
    }

    /**
     * A grant for a domain app.url has left is due at once: app.url just followed the cabinet to a new domain.
     *
     * @param array{issued_at: int, refresh_at: int, grace_until: int, ...}|null $grant
     */
    private static function isDue(?array $grant, int $now, bool $early, string $host): bool
    {
        return (
            $grant === null
            || $grant['refresh_at'] <= $now
            || !self::fitsSite($grant, $host)
            || $early
            && $grant['issued_at'] <= ( $now - self::EARLY_INTERVAL )
        );
    }

    /**
     * One grant file serves every package: a grant for the domain the cabinet moved to, written while `app.url`
     * still names the old one, would stop the old packages long before their grace runs out.
     *
     * @param array{issued_at: int, refresh_at: int, grace_until: int, ...}|null $grant
     * @phpstan-assert-if-true array{issued_at: int, refresh_at: int, grace_until: int, ...} $grant
     */
    private static function fitsSite(?array $grant, string $host): bool
    {
        $domain = DomainCheck::normalize((string) ( $grant['domain'] ?? '' ));

        return $grant !== null && $domain !== '' && DomainCheck::covers($domain, $host);
    }

    /** @return array{payload: string, signature: string}|null */
    private static function envelope(mixed $value): ?array
    {
        if (
            !is_array($value)
            || !is_string($value['payload'] ?? null)
            || strlen($value['payload']) > 120000
            || !is_string($value['signature'] ?? null)
            || strlen($value['signature']) !== 88
        ) {
            return null;
        }

        return ['payload' => $value['payload'], 'signature' => $value['signature']];
    }

    /**
     * The cached grant's payload, signature unchecked: only the encoded guard can verify it, so this answer
     * may only ever keep code from loading, never let it load.
     *
     * @return array{issued_at: int, refresh_at: int, grace_until: int, ...}|null
     */
    public static function read(string $directory, #[\SensitiveParameter] string $token): ?array
    {
        return self::readPayload($directory . '/' . hash('sha256', $token));
    }

    /** @return array{issued_at: int, refresh_at: int, grace_until: int, ...}|null */
    private static function readPayload(string $path): ?array
    {
        $raw = @file_get_contents($path, false, null, 0, 131072);
        $envelope = $raw === false ? null : self::envelope(json_decode($raw, true));

        return $envelope === null ? null : self::payload($envelope);
    }

    /** @param array{payload: string, signature: string} $envelope
     *  @return array{issued_at: int, refresh_at: int, grace_until: int, ...}|null
     */
    private static function payload(array $envelope): ?array
    {
        $payload = base64_decode($envelope['payload'], true);
        $grant = $payload === false ? null : json_decode($payload, true);
        if (
            !is_array($grant)
            || !is_int($grant['issued_at'] ?? null)
            || !is_int($grant['refresh_at'] ?? null)
            || !is_int($grant['grace_until'] ?? null)
            || $grant['issued_at'] > ( time() + 300 )
            || ( $grant['refresh_at'] - $grant['issued_at'] ) < 21600
            || ( $grant['refresh_at'] - $grant['issued_at'] ) > 43200
            || ( $grant['grace_until'] - $grant['issued_at'] ) !== 172800
        ) {
            return null;
        }

        return $grant;
    }

    /** @return resource|false */
    private static function openLock(string $directory, string $path)
    {
        if (!is_dir($directory) && !@mkdir($directory, 0o700, true) && !is_dir($directory)) {
            return false;
        }

        return @fopen($path . '.refresh', 'c+');
    }

    /** @param resource $lock */
    private static function schedule($lock, int $next, int $failures): void
    {
        rewind($lock);
        ftruncate($lock, 0);
        fwrite($lock, json_encode(['next' => $next, 'failures' => $failures], JSON_THROW_ON_ERROR));
        fflush($lock);
    }

    /** @param array{payload: string, signature: string} $envelope */
    private static function replace(string $path, array $envelope): bool
    {
        $temp = @tempnam(dirname($path), '.grant');
        if ($temp === false) {
            return false;
        }
        $data = json_encode($envelope);
        if ($data === false || @file_put_contents($temp, $data) === false || !@rename($temp, $path)) {
            @unlink($temp);

            return false;
        }
        // The encoded guard keeps the grant it booted with: it would refuse a module the new one has just licensed.
        unset($GLOBALS['fluteSignedInstallationGrants']);

        return true;
    }
}
