<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Queue\Jobs\BatchNotificationJob;
use Flute\Core\Queue\QueueService;
use Throwable;

/**
 * Queue-backed dispatch for large in-app broadcasts: above the threshold, one BatchNotificationJob per chunk.
 *
 *
 * Delivery needs no `queue:work` worker: cron:run drains a bounded batch every tick.
 */
class NotificationBatchQueue
{
    /** Above this many recipients the broadcast goes through the queue. */
    public const QUEUE_THRESHOLD = 100;

    public const CHUNK_SIZE = 500;

    /** Window in which an identical notification counts as a duplicate. */
    private const DUPLICATE_WINDOW = '-1 hour';

    public function shouldQueue(int $recipientCount): bool
    {
        if ($recipientCount <= self::QUEUE_THRESHOLD) {
            return false;
        }

        return $this->queueIsAvailable();
    }

    /**
     * Chunk the recipient ids and push one BatchNotificationJob per chunk.
     *
     * @param array<int, int> $userIds Normalized (positive, unique) user ids.
     * @return int Number of recipients scheduled.
     */
    public function dispatch(array $userIds, string $title, string $content, ?string $icon, ?string $url): int
    {
        foreach (array_chunk($userIds, self::CHUNK_SIZE) as $chunk) {
            $this->push([
                'user_ids' => array_values($chunk),
                'title' => $title,
                'content' => $content,
                'icon' => $icon,
                'url' => $url,
            ]);
        }

        return count($userIds);
    }

    /**
     * Drops users who already got the same title and content within the last hour (the exact column tuple).
     * Fails open: a broken lookup sends duplicates rather than dropping the whole chunk.
     *
     * @param array<int, mixed> $userIds
     * @return array<int, int>
     */
    public function filterUserIdsWithoutRecentDuplicate(array $userIds, string $title, string $content): array
    {
        $normalized = [];
        foreach ($userIds as $userId) {
            if (is_int($userId) && $userId > 0) {
                $normalized[$userId] = $userId;
            } elseif (is_string($userId) && ctype_digit(trim($userId)) && (int) trim($userId) > 0) {
                $normalized[(int) trim($userId)] = (int) trim($userId);
            }
        }

        $normalized = array_values($normalized);
        if (empty($normalized)) {
            return [];
        }

        // Match the value the synchronous insert path actually stores.
        $title = strip_tags($title, '<b><i><strong><em>');
        $since = ( new DateTimeImmutable(self::DUPLICATE_WINDOW) )->format('Y-m-d H:i:s');

        try {
            $rows = db()
                ->select('user_id')
                ->from('notifications')
                ->where('user_id', 'IN', new Parameter($normalized))
                ->andWhere('title', $title)
                ->andWhere('content', $content)
                ->andWhere('created_at', '>=', $since)
                ->fetchAll();
        } catch (Throwable $e) {
            logs()->warning('Notification batch dedupe lookup failed: ' . $e->getMessage());

            return $normalized;
        }

        $existing = [];
        foreach ($rows as $row) {
            $existing[(int) ( $row['user_id'] ?? 0 )] = true;
        }

        return array_values(array_filter($normalized, static fn(int $userId): bool => !isset($existing[$userId])));
    }

    /**
     * Seam for tests: real queue availability = non-sync driver + table exists.
     */
    protected function queueIsAvailable(): bool
    {
        try {
            if (config('queue.default') === 'sync') {
                return false;
            }

            $database = db();

            return $database->hasTable('queue_jobs');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Seam for tests: push one chunk payload onto the queue.
     *
     * @param array<string, mixed> $payload
     */
    protected function push(array $payload): void
    {
        app(QueueService::class)->push(BatchNotificationJob::class, $payload);
    }
}
