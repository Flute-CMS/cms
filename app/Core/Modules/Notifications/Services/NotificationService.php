<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Services;

use Cycle\ORM\RepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Services\Concerns\HandlesNotificationCache;
use Flute\Core\Modules\Notifications\Services\Concerns\QueriesNotifications;
use Throwable;

class NotificationService
{
    use HandlesNotificationCache;
    use QueriesNotifications;

    protected ?RepositoryInterface $noteRepository = null;

    /**
     * @param User $user The user to whom the notification is intended.
     * @param string $title The title of the notification.
     * @param string $content The content of the notification.
     * @param string|null $icon The icon of the notification.
     * @throws Throwable
     */
    public function createTextNotification(
        User $user,
        string $title,
        string $content,
        ?string $icon = null,
        ?string $url = null,
        ?User $actor = null,
    ): void {
        $notification = new Notification();
        $notification->user = $user;
        $notification->title = strip_tags($title, '<b><i><strong><em>');
        $notification->content = $content;
        $notification->type = 'text';
        $notification->icon = $icon;
        $notification->url = $url;
        $notification->setExtraData($this->actorExtra($actor));
        $this->create($notification);
    }

    /**
     * The actor a notification is about, copied into extra_data: no per-row user loads, and it survives the actor's deletion.
     *
     * @param array<string, mixed> $extra Merged under the actor key.
     * @return array<string, mixed>|null
     */
    private function actorExtra(?User $actor, array $extra = []): ?array
    {
        if ($actor === null) {
            return $extra ?: null;
        }

        return $extra
        + [
            'actor' => [
                'id' => $actor->id,
                'name' => $actor->name,
                'avatar' => $actor->getAvatarUrl(),
                'frame' => $actor->getAvatarFrame(),
                // Read by the recipient, not by the actor who is the viewer now.
                'url' => $actor->hidden ? null : $actor->profileUrlForViewer(),
                'online' => $actor->isOnline(),
            ],
        ];
    }

    /**
     * Create the same text notification for many users without hydrating users or notification entities.
     *
     * @param array<int,mixed> $userIds
     * @return int Inserted (sync path) or scheduled (queued path) recipients.
     */
    public function createTextNotificationsForUserIds(
        array $userIds,
        string $title,
        string $content,
        ?string $icon = null,
        ?string $url = null,
    ): int {
        $userIds = $this->normalizeUserIds($userIds);
        if (empty($userIds)) {
            return 0;
        }

        $batchQueue = $this->batchQueue();
        if ($batchQueue->shouldQueue(count($userIds))) {
            return $batchQueue->dispatch($userIds, $title, $content, $icon, $url);
        }

        return $this->insertTextNotificationsForUserIds($userIds, $title, $content, $icon, $url);
    }

    /**
     * Synchronous insert for a normalized id list, called per chunk by BatchNotificationJob; must never re-enter the queue decision.
     *
     * @param array<int,mixed> $userIds
     * @param array<string, mixed>|null $extra
     */
    public function insertTextNotificationsForUserIds(
        array $userIds,
        string $title,
        string $content,
        ?string $icon = null,
        ?string $url = null,
        ?array $extra = null,
    ): int {
        $userIds = $this->normalizeUserIds($userIds);
        if (empty($userIds)) {
            return 0;
        }

        // Raw insert bypasses the ORM's timezone handling: stamp UTC like the
        // driver does, or a broadcast lands in the feed dated in the future.
        $createdAt = ( new DateTimeImmutable('now', new DateTimeZone('UTC')) )->format('Y-m-d H:i:s');
        $title = strip_tags($title, '<b><i><strong><em>');
        $inserted = 0;
        $database = db();

        $database->transaction(static function () use (
            $database,
            $userIds,
            $title,
            $content,
            $icon,
            $url,
            $createdAt,
            $extra,
            &$inserted,
        ): void {
            foreach ($userIds as $userId) {
                $database
                    ->insert('notifications')
                    ->values([
                        'user_id' => $userId,
                        'icon' => $icon,
                        'url' => $url,
                        'title' => $title,
                        'content' => $content,
                        'type' => 'text',
                        'extra_data' => $extra ? json_encode($extra, JSON_UNESCAPED_UNICODE) : null,
                        'viewed' => false,
                        'created_at' => $createdAt,
                        'updated_at' => null,
                    ])
                    ->run();

                $inserted++;
            }
        });

        if ($inserted > 0) {
            $this->invalidateCache();
        }

        return $inserted;
    }

    /**
     * @param User $user The user to whom the notification is intended.
     * @param string $title The title of the notification.
     * @param string $content The content of the notification.
     * @param array $buttons Array of buttons.
     * @param string|null $icon The icon of the notification.
     * @throws Throwable
     */
    public function createButtonNotification(
        User $user,
        string $title,
        string $content,
        array $buttons,
        ?string $icon = null,
        ?User $actor = null,
    ): void {
        $notification = new Notification();
        $notification->user = $user;
        $notification->title = $title;
        $notification->content = $content;
        $notification->type = 'button';
        $notification->setExtraData($this->actorExtra($actor, ['buttons' => $buttons]));
        $notification->icon = $icon;
        $this->create($notification);
    }

    /**
     * @param User $user The user to whom the notification is intended.
     * @param string $title The title of the notification.
     * @param string $content The content of the notification.
     * @param string $fileUrl The URL of the file.
     * @param string|null $icon The icon of the notification.
     * @throws Throwable
     */
    public function createFileNotification(
        User $user,
        string $title,
        string $content,
        string $fileUrl,
        ?string $icon = null,
        ?User $actor = null,
    ): void {
        $notification = new Notification();
        $notification->user = $user;
        $notification->title = $title;
        $notification->content = $content;
        $notification->type = 'file';
        $notification->url = $fileUrl;
        $notification->icon = $icon;
        $notification->setExtraData($this->actorExtra($actor));
        $this->create($notification);
    }

    /**
     * @param int $id The identifier of the notification.
     * @throws Throwable
     */
    public function setViewed(int $id): void
    {
        $note = Notification::query()
            ->where([
                'user_id' => user()->id,
                'id' => $id,
            ])
            ->fetchOne();

        if ($note === null) {
            return;
        }

        if (!$note->viewed) {
            $note->viewed = true;
            transaction($note)->run();
            $this->invalidateCache();
        }
    }

    /**
     * @throws Throwable
     */
    public function markAllAsRead(): void
    {
        // One statement, not one UPDATE per notification: a long-unread account has hundreds.
        db()->update(
            'notifications',
            ['viewed' => true, 'updated_at' => new DateTimeImmutable()],
            ['user_id' => user()->id, 'viewed' => false],
        )->run();
        $this->invalidateCache();
    }

    /**
     * @param int $id The identifier of the notification.
     * @throws Throwable
     */
    public function delete(int $id): void
    {
        $note = Notification::query()
            ->where([
                'user_id' => user()->id,
                'id' => $id,
            ])
            ->fetchOne();

        if ($note === null) {
            return;
        }

        transaction($note, 'delete')->run();
        $this->invalidateCache();
    }

    /**
     * @param Notification $note The notification to create.
     * @throws Throwable
     */
    public function create(Notification $note): void
    {
        $note->saveOrFail();
        $this->invalidateCache();
    }

    /**
     * @throws Throwable
     */
    public function clear(): void
    {
        db()->delete('notifications', ['user_id' => user()->id])->run();
        $this->invalidateCache();
    }

    /**
     * Seam for tests: resolve the batch-queue dispatcher from the container.
     */
    protected function batchQueue(): NotificationBatchQueue
    {
        return app(NotificationBatchQueue::class);
    }

    /**
     * @param array<int,mixed> $userIds
     * @return array<int,int>
     */
    protected function normalizeUserIds(array $userIds): array
    {
        $normalized = [];

        foreach ($userIds as $userId) {
            if (is_int($userId)) {
                $normalizedId = $userId;
            } elseif (is_string($userId) && ctype_digit(trim($userId))) {
                $normalizedId = (int) trim($userId);
            } else {
                continue;
            }

            if ($normalizedId > 0) {
                $normalized[$normalizedId] = $normalizedId;
            }
        }

        return array_values($normalized);
    }
}
