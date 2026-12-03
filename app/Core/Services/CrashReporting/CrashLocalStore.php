<?php

declare(strict_types = 1);

namespace Flute\Core\Services\CrashReporting;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\Entities\CrashGroup;
use Flute\Core\Database\Entities\CrashOccurrence;

/**
 * Built-in local crash aggregation: always on, independent of the remote app.share flag.
 *
 *
 * Fully fail-safe: any error here is swallowed so it can never break the
 * request or mask the original throwable. Unavailable before the app boots
 * (no DB) — the file/emergency path in fatal-error-handler.php covers that.
 */
final class CrashLocalStore
{
    private const MAX_OCCURRENCES_PER_GROUP = 50;

    /** @var array<string,true> per-(request,fingerprint) dedup guard */
    private static array $seen = [];

    public static function record(array $payload, string $fingerprint): void
    {
        if (!self::available()) {
            return;
        }

        // Group purely by exception identity (class:file:line), NOT by source:
        // the same throwable reaches this sink via several paths (index /
        // uncaught / log.*) each with its own source, and the remote fingerprint
        // folds source in — which would split one bug into several groups.
        $localFingerprint = self::localFingerprint($payload, $fingerprint);

        // De-dup within a single request so count tracks requests-affected, not
        // how many handlers re-reported the same throwable. Keyed by request id
        // so a recurrence in a later request (same FPM worker) still counts.
        $requestId = self::currentRequestId();
        $dedupKey = ( $requestId ?? 'cli' ) . ':' . $localFingerprint;

        if (isset(self::$seen[$dedupKey])) {
            return;
        }
        if (count(self::$seen) > 5000) {
            self::$seen = [];
        }
        self::$seen[$dedupKey] = true;

        try {
            if ($requestId !== null) {
                $payload['request_id'] = $requestId;
            }

            $now = new DateTimeImmutable();
            $group = CrashGroup::query()->where('fingerprint', $localFingerprint)->fetchOne();

            if ($group === null) {
                $group = new CrashGroup();
                $group->fingerprint = $localFingerprint;
                $group->firstSeen = $now;
                $group->count = 0;
            }

            $group->exceptionClass = self::clip((string) ( $payload['exception_class'] ?? 'Unknown' ), 255);
            $group->message = self::clip((string) ( $payload['message'] ?? '' ), 60000);
            $group->file = isset($payload['file']) ? self::clip((string) $payload['file'], 255) : null;
            $group->line = isset($payload['line']) ? (int) $payload['line'] : null;
            $group->source = self::clip((string) ( $payload['source'] ?? 'unknown' ), 255);
            $group->count++;
            $group->lastSeen = $now;
            $group->resolvedAt = null;
            $group->save();

            $occurrence = new CrashOccurrence();
            $occurrence->group = $group;
            $occurrence->payload = $payload;
            $occurrence->save();

            self::prune($group);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }
    }

    private static function available(): bool
    {
        try {
            return App::getInstance()->isBooted() && class_exists(CrashGroup::class);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Stable, source-independent grouping key: exception class + origin file:line.
     * Falls back to the caller's fingerprint when the payload lacks identity.
     */
    private static function localFingerprint(array $payload, string $fallback): string
    {
        $class = (string) ( $payload['exception_class'] ?? '' );
        $file = (string) ( $payload['file'] ?? '' );
        $line = (string) ( $payload['line'] ?? '' );

        if ($class === '' && $file === '') {
            return $fallback;
        }

        return md5($class . ':' . $file . ':' . $line);
    }

    /**
     * Per-request correlation id set by RequestIdMiddleware (also tagged onto
     * Monolog records), so an occurrence can be traced back to its request/logs.
     */
    private static function currentRequestId(): ?string
    {
        try {
            if (!function_exists('request')) {
                return null;
            }

            $id = request()->attributes->get('request_id');

            return is_string($id) && $id !== '' ? $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Keep only the most recent MAX_OCCURRENCES_PER_GROUP rows per group so the
     * occurrence table stays bounded without a cron job.
     */
    private static function prune(CrashGroup $group): void
    {
        try {
            $rows = CrashOccurrence::query()->where('group_id', $group->id)->orderBy('id', 'DESC')->fetchAll();

            foreach (array_slice($rows, self::MAX_OCCURRENCES_PER_GROUP) as $old) {
                $old->delete();
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }
    }

    private static function clip(string $value, int $max): string
    {
        return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
    }
}
