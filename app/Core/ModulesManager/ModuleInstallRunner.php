<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager;

use Flute\Core\Queue\Jobs\InstallMarketplaceModuleJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Update\Package\PackageRuntime;
use Throwable;

/**
 * Catalogue install from the admin: queued only with a live worker; otherwise the first drive() poll runs it inline.
 * State: `pending → running → done | failed`; the job reports its own outcome here, whoever runs it.
 *
 * ponytail: inline install within one request (900 s, survives a closed tab);
 * a stuck `queued` record (worker died after the push) waits for the TTL.
 */
final class ModuleInstallRunner
{
    public const PENDING = 'pending';

    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const PREPARING = 'preparing';

    public const DONE = 'done';

    public const FAILED = 'failed';

    private const TTL = 900;

    /** Record an install; queue it only when a worker is alive to take it. */
    public static function request(string $slug): string
    {
        if (app(QueueService::class)->workerAlive()) {
            self::queue($slug);

            return self::QUEUED;
        }

        self::mark($slug, self::PENDING);

        return self::PENDING;
    }

    /**
     * Queues an install for a caller with no page to poll drive(), e.g. the setup wizard.
     */
    public static function queue(string $slug): void
    {
        self::mark($slug, self::QUEUED);
        app(QueueService::class)->push(InstallMarketplaceModuleJob::class, [
            'slug' => $slug,
            'activate' => true,
            'queued' => true,
            'deadline' => time() + self::TTL,
            'runtime' => PackageRuntime::current()->forQueue(),
        ]);
    }

    /** @return array{state: string, error: string, retry_after?: int, help_url?: string} */
    public static function drive(string $slug): array
    {
        $taken = self::take($slug);
        if ($taken === null) {
            return self::state($slug);
        }

        @set_time_limit(self::TTL);
        ignore_user_abort(true);

        try {
            app(InstallMarketplaceModuleJob::class)->handle([
                'slug' => $slug,
                'activate' => true,
                'deadline' => $taken['deadline'],
            ]
            + ( $taken['payload'] ?? [] ));
        } catch (Throwable $e) {
            if (self::state($slug)['state'] !== self::FAILED) {
                self::mark($slug, self::FAILED, $e->getMessage());
            }
        }

        return self::state($slug);
    }

    /** @param array<string, mixed> $payload */
    public static function prepare(string $slug, int $delay, array $payload): bool
    {
        $deadline = (int) ( $payload['deadline'] ?? ( time() + self::TTL ) );
        $payload['deadline'] = $deadline;
        $retryAt = time() + $delay;
        if ($retryAt >= $deadline) {
            return false;
        }

        self::change(static function (array $records) use ($slug, $deadline, $retryAt, $payload): array {
            $records[strtolower($slug)] = [
                'state' => self::PREPARING,
                'error' => '',
                'deadline' => $deadline,
                'retry_at' => $retryAt,
                'payload' => $payload,
                'until' => $deadline + self::TTL,
            ];

            return [$records, null];
        });

        if (( $payload['queued'] ?? false ) === true && config('queue.default') !== 'sync') {
            try {
                app(QueueService::class)->push(
                    InstallMarketplaceModuleJob::class,
                    ['resume_at' => $retryAt] + $payload,
                    $delay,
                );
            } catch (Throwable $e) {
                logs('modules')->warning('Could not schedule package preparation retry', ['exception' => $e]);
            }
        }

        return true;
    }

    public static function isBusy(string $state): bool
    {
        return in_array($state, [self::PENDING, self::QUEUED, self::RUNNING, self::PREPARING], true);
    }

    public static function resume(string $slug, int $retryAt): bool
    {
        return self::take($slug, $retryAt) !== null;
    }

    /** @return array<string, mixed>|null */
    private static function take(string $slug, ?int $retryAt = null): ?array
    {
        return self::change(static function (array $records) use ($slug, $retryAt): array {
            $key = strtolower($slug);
            $record = $records[$key] ?? [];
            $state = $record['state'] ?? '';
            $due = $record['retry_at'] ?? 0;
            $now = time();

            if (
                $state === self::PREPARING && $due <= $now && ( $retryAt === null || $retryAt === $due )
                || $state === self::PENDING && $retryAt === null
            ) {
                $record['deadline'] ??= $now + self::TTL;
                $records[$key] = ['state' => self::RUNNING, 'error' => '', 'until' => $now + self::TTL];

                return [$records, $record];
            }

            return [$records, null];
        });
    }

    /** @return array{state: string, error: string, retry_after?: int, help_url?: string} */
    public static function state(string $slug): array
    {
        return self::stateOf(self::records(self::file())[strtolower($slug)] ?? []);
    }

    /** @return array<string, array{state: string, error: string, retry_after?: int, help_url?: string}> */
    public static function states(): array
    {
        return array_map(self::stateOf(...), self::records(self::file()));
    }

    /** @return array{state: string, error: string, retry_after?: int, help_url?: string} */
    private static function stateOf(array $record): array
    {
        $result = ['state' => (string) ( $record['state'] ?? '' ), 'error' => (string) ( $record['error'] ?? '' )];
        if ($result['state'] === self::PREPARING) {
            $result['retry_after'] = max(1, (int) ( $record['retry_at'] ?? 0 ) - time());
        }
        if (is_string($record['help_url'] ?? null) && $record['help_url'] !== '') {
            $result['help_url'] = $record['help_url'];
        }

        return $result;
    }

    public static function mark(string $slug, string $state, string $error = '', string $helpUrl = ''): void
    {
        self::change(static function (array $records) use ($slug, $state, $error, $helpUrl): array {
            $records[strtolower($slug)] = [
                'state' => $state,
                'error' => $error,
                'help_url' => $helpUrl,
                'until' => time() + self::TTL,
            ];

            return [$records, null];
        });
    }

    public static function forget(string $slug): void
    {
        self::change(static function (array $records) use ($slug): array {
            unset($records[strtolower($slug)]);

            return [$records, null];
        });
    }

    /** Where the records are kept; a test points it at a file of its own. */
    public static function keepIn(?string $file): void
    {
        self::$file = $file;
    }

    private static ?string $file = null;

    /**
     * The records sit in a file, not in the cache: an install empties the whole
     * cache, and the installs asked for after it would be forgotten with it.
     *
     * @param string|resource $from the file, or its handle when the caller holds the lock
     * @return array<string, array<string, mixed>>
     */
    private static function records(mixed $from): array
    {
        if (is_string($from)) {
            $handle = @fopen($from, 'r');
            if ($handle === false) {
                return [];
            }

            // Shared: a write in progress has the file empty for a moment.
            flock($handle, LOCK_SH);
            $text = stream_get_contents($handle);
            flock($handle, LOCK_UN);
            fclose($handle);
        } else {
            rewind($from);
            $text = stream_get_contents($from);
        }

        $records = json_decode((string) $text, true);

        return array_filter(
            is_array($records) ? $records : [],
            static fn(mixed $row): bool => is_array($row) && (int) ( $row['until'] ?? 0 ) > time(),
        );
    }

    /**
     * One read-change-write under the lock.
     *
     * @param callable(array<string, array<string, mixed>>): array{array<string, array<string, mixed>>, mixed} $edit the records after it, and what to answer
     */
    private static function change(callable $edit): mixed
    {
        $handle = @fopen(self::file(), 'c+');
        if ($handle === false) {
            logs('modules')->warning('Module install records cannot be written: ' . self::file());

            return null;
        }

        flock($handle, LOCK_EX);
        [$records, $answer] = $edit(self::records($handle));
        // Encoded before the file is emptied: an error text in a legacy encoding must not cost the other records.
        $text = json_encode($records, JSON_INVALID_UTF8_SUBSTITUTE);

        if (is_string($text)) {
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $text);
        }

        flock($handle, LOCK_UN);
        fclose($handle);

        return $answer;
    }

    private static function file(): string
    {
        return (
            self::$file
            ?? ( defined('BASE_PATH') ? rtrim(BASE_PATH, '/\\') . '/' : '' ) . 'storage/app/module-installs.json'
        );
    }
}
