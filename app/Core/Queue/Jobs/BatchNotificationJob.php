<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Core\Modules\Notifications\Services\NotificationBatchQueue;
use Flute\Core\Modules\Notifications\Services\NotificationService;
use Flute\Core\Queue\Contracts\JobInterface;

/**
 * Inserts one chunk of a large in-app notification broadcast.
 *
 * Idempotent-friendly: users that already received an identical notification
 * (same title/content) within the last hour are skipped, so a retried or
 * double-dispatched job does not double-notify anyone.
 */
final class BatchNotificationJob implements JobInterface
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly NotificationBatchQueue $batchQueue,
    ) {
    }

    public function handle(array $payload): void
    {
        $userIds = is_array($payload['user_ids'] ?? null) ? $payload['user_ids'] : [];
        $title = is_scalar($payload['title'] ?? null) ? (string) $payload['title'] : '';
        $content = is_scalar($payload['content'] ?? null) ? (string) $payload['content'] : '';
        $icon = is_string($payload['icon'] ?? null) ? $payload['icon'] : null;
        $url = is_string($payload['url'] ?? null) ? $payload['url'] : null;

        if ($userIds === [] || $title === '' || $content === '') {
            return;
        }

        $userIds = $this->batchQueue->filterUserIdsWithoutRecentDuplicate($userIds, $title, $content);

        if ($userIds === []) {
            return;
        }

        // Re-run the synchronous insert path for this chunk only — never the
        // queue-deciding entry point, so a chunk can never re-queue itself.
        $this->notifications->insertTextNotificationsForUserIds($userIds, $title, $content, $icon, $url);
    }
}
