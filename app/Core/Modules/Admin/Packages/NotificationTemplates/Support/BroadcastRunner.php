<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\NotificationBroadcast;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\FileLockService;

/** Progress is written after every batch: a cancel lands before the next one and a crash resumes after the last person handled. */
final class BroadcastRunner
{
    private const TABLE = 'notification_broadcasts';

    /**
     * @param array<string, mixed> $draft a complete wizard draft
     */
    public function create(array $draft, ?User $author, ?DateTimeImmutable $at = null): NotificationBroadcast
    {
        $broadcast = new NotificationBroadcast();
        $broadcast->audience = array_intersect_key($draft, array_flip(['target', 'roles', 'users', 'days', 'server']));
        $broadcast->channels = array_values(array_filter((array) ( $draft['channels'] ?? ['inapp'] ), 'is_string'));
        $broadcast->title = (string) ( $draft['title'] ?? '' );
        $broadcast->content = (string) ( $draft['content'] ?? '' );
        $broadcast->icon = isset($draft['icon']) && is_string($draft['icon']) ? $draft['icon'] : null;
        $broadcast->url =
            isset($draft['url']) && is_string($draft['url']) && $draft['url'] !== '' ? $draft['url'] : null;
        $broadcast->rate = max(0, (int) ( $draft['rate'] ?? 0 ));
        $broadcast->total = ( new BroadcastRecipientResolver() )->count($broadcast->audience);
        $broadcast->author = $author;
        $broadcast->scheduledAt = $at ?? new DateTimeImmutable();
        $broadcast->save();

        return $broadcast;
    }

    public function tick(?DateTimeImmutable $now = null): int
    {
        $ids = db()
            ->select('id')
            ->from(self::TABLE)
            ->where('status', 'IN', new Parameter([NotificationBroadcast::SCHEDULED, NotificationBroadcast::SENDING]))
            ->where('scheduled_at', '<=', $now ?? new DateTimeImmutable())
            ->orderBy('id', 'ASC')
            ->fetchAll();

        $handled = 0;
        foreach ($ids as $row) {
            $handled += $this->step((int) $row['id']);
        }

        return $handled;
    }

    /**
     * A step already running elsewhere is skipped.
     *
     * @return int people handled in this step
     */
    public function step(int $id): int
    {
        $handle = FileLockService::acquireLock(storage_path('app/locks/broadcast-' . $id . '.lock'));
        if ($handle === false) {
            return 0;
        }

        try {
            $row = $this->row($id);
            if (
                $row === null
                || !in_array($row['status'], [NotificationBroadcast::SCHEDULED, NotificationBroadcast::SENDING], true)
            ) {
                return 0;
            }

            $this->write($id, ['status' => NotificationBroadcast::SENDING]);

            $audience = (array) json_decode((string) $row['audience'], true);
            $draft = $audience
            + [
                'title' => (string) $row['title'],
                'content' => (string) $row['content'],
                'icon' => $row['icon'],
                'url' => $row['url'],
                'channels' => (array) json_decode((string) $row['channels'], true),
            ];
            $rate = (int) $row['rate'];
            $limit = $rate > 0 ? $rate : PHP_INT_MAX;
            $sender = new BroadcastSender();
            $processed = (int) $row['processed'];
            $reached = (int) $row['reached'];
            $done = 0;

            foreach (( new BroadcastRecipientResolver() )->batches(
                $audience,
                (int) $row['last_user_id'],
                min(BroadcastRecipientResolver::RECIPIENT_BATCH_SIZE, $limit),
            ) as $batch) {
                if ($done > 0 && ( $this->row($id)['status'] ?? '' ) !== NotificationBroadcast::SENDING) {
                    return $done;
                }

                $batch = array_slice($batch, 0, $limit - $done);
                if ($batch === []) {
                    return $done;
                }
                $reached += $sender->sendTo($draft, $batch);
                $processed += count($batch);
                $done += count($batch);
                $this->write($id, ['last_user_id' => max($batch), 'processed' => $processed, 'reached' => $reached]);

                if ($done >= $limit) {
                    return $done;
                }
            }

            $this->write($id, ['status' => NotificationBroadcast::DONE, 'finished_at' => new DateTimeImmutable()]);

            return $done;
        } finally {
            FileLockService::releaseLock($handle);
        }
    }

    /** @return bool false when it had already finished or been cancelled */
    public function cancel(int $id): bool
    {
        return (
            db()
                ->update(self::TABLE)
                ->values([
                    'status' => NotificationBroadcast::CANCELLED,
                    'finished_at' => new DateTimeImmutable(),
                    'updated_at' => new DateTimeImmutable(),
                ])
                ->where('id', $id)
                ->where(
                    'status',
                    'IN',
                    new Parameter([NotificationBroadcast::SCHEDULED, NotificationBroadcast::SENDING]),
                )
                ->run() > 0
        );
    }

    /** @return array<string, mixed>|null */
    private function row(int $id): ?array
    {
        $rows = db()->select()->from(self::TABLE)->where('id', $id)->limit(1)->fetchAll();

        return $rows[0] ?? null;
    }

    /**
     * A cancelled broadcast is never written back to life.
     *
     * @param array<string, mixed> $values
     */
    private function write(int $id, array $values): void
    {
        db()
            ->update(self::TABLE)
            ->values($values + ['updated_at' => new DateTimeImmutable()])
            ->where('id', $id)
            ->where('status', '!=', NotificationBroadcast::CANCELLED)
            ->run();
    }
}
