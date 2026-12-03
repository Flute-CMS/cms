<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\Packages\Update\Support\UpdateRunner;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Update\Package\PackageRuntime;

/**
 * Async apply of a single update target, drained off the queue by the cron tick.
 *
 * Payload: ['type' => 'module'|'theme', 'id' => '<id>']. The engine updates through the journaled runner instead.
 *
 * Download, apply and cache-bust (under the update lock) live in {@see UpdateRunner}; this job wraps them.
 */
final class ApplyUpdateJob implements JobInterface
{
    /** Seconds this job may legitimately run before its reservation counts as abandoned. */
    public const TIMEOUT = 3600;

    public function handle(array $payload): void
    {
        $type = (string) ( $payload['type'] ?? '' );
        if ($type === '') {
            return;
        }

        $runner = new UpdateRunner();
        $auditor = new UpdateAuditor();

        $id = isset($payload['id']) ? (string) $payload['id'] : null;
        $version = isset($payload['version']) ? (string) $payload['version'] : null;

        $result = $runner->applyOne($type, $id, $version, PackageRuntime::fromQueue($payload['runtime'] ?? null));
        if (isset($result['retry_after'])) {
            return;
        }
        $auditor->completed($type, $id, (bool) ( $result['ok'] ?? false ), [
            'message' => $result['message'] ?? null,
            'version' => $version,
        ]);

        if (!( $result['ok'] ?? false )) {
            logs('queue')->error('ApplyUpdateJob failed: ' . (string) ( $result['message'] ?? 'unknown' ), [
                'payload' => $payload,
            ]);
        }
    }
}
