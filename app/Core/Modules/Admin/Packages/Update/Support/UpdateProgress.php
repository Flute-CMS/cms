<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support;

/**
 * The one running update, shared by the queuing request, the queue worker and the polling page via one cache record.
 *
 * Record: `{target, version, status: queued|running|done|failed, step, message, started, updated}`.
 */
final class UpdateProgress
{
    public const STEPS = ['download', 'verify', 'backup', 'apply', 'migrate'];

    private const KEY = 'admin.update.progress';

    // ponytail: the job's own timeout (ApplyUpdateJob::TIMEOUT) plus slack; a
    // worker that died mid-run leaves a "running" record until this expires.
    private const TTL = 7200;

    public static function start(string $target, string $version): void
    {
        $now = time();
        self::write([
            'target' => $target,
            'version' => $version,
            'status' => 'queued',
            'step' => null,
            'message' => null,
            'started' => $now,
            'updated' => $now,
        ]);
    }

    /** Move the live record of `$target` to `$step`. No such record (bulk apply runs inline) = no-op. */
    public static function step(string $target, string $step): void
    {
        $record = self::live($target);
        if ($record === null) {
            return;
        }

        self::write(['status' => 'running', 'step' => $step, 'updated' => time()] + $record);
    }

    public static function finish(string $target, bool $ok, ?string $message = null): void
    {
        $record = self::live($target);
        if ($record === null) {
            return;
        }

        self::write(['status' => $ok ? 'done' : 'failed', 'message' => $message, 'updated' => time()] + $record);
    }

    /** @return array<string, mixed>|null */
    public static function current(): ?array
    {
        $record = cache()->get(self::KEY);

        return is_array($record) && isset($record['status'], $record['target']) ? $record : null;
    }

    /** A queued or running update. */
    public static function active(): bool
    {
        $record = self::current();

        return $record !== null && in_array(self::view($record, time())['status'], ['queued', 'running'], true);
    }

    public static function clear(): void
    {
        cache()->delete(self::KEY);
    }

    /**
     * The step list for a record at time `$now`.
     *
     * @param array<string, mixed> $record
     * @return array{status: string, steps: list<array{key: string, state: string}>, index: int, total: int, percent: int, elapsed: int}
     */
    public static function view(array $record, int $now): array
    {
        $status = (string) ( $record['status'] ?? 'queued' );
        $started = (int) ( $record['started'] ?? $now );
        $total = count(self::STEPS);
        $at = array_search($record['step'] ?? null, self::STEPS, true);
        $at = $at === false ? -1 : $at;

        $steps = [];
        foreach (self::STEPS as $i => $key) {
            $state = match (true) {
                $status === 'done', $i < $at => 'done',
                $i === $at && $status === 'failed' => 'failed',
                $i === $at && $status === 'running' => 'current',
                default => 'pending',
            };
            $steps[] = ['key' => $key, 'state' => $state];
        }

        $done = count(array_filter($steps, static fn(array $s): bool => $s['state'] === 'done'));
        $end = in_array($status, ['done', 'failed'], true) ? (int) ( $record['updated'] ?? $now ) : $now;

        return [
            'status' => $status,
            'steps' => $steps,
            'index' => $status === 'done' ? $total : max(1, min($total, $at + 1)),
            'total' => $total,
            'percent' => (int) round(( ( $done + ( $status === 'running' ? 0.5 : 0 ) ) / $total ) * 100),
            'elapsed' => max(0, $end - $started),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function live(string $target): ?array
    {
        $record = self::current();

        return $record !== null
        && $record['target'] === $target
        && in_array($record['status'], ['queued', 'running'], true)
            ? $record
            : null;
    }

    /** @param array<string, mixed> $record */
    private static function write(array $record): void
    {
        cache()->set(self::KEY, $record, self::TTL);
    }
}
