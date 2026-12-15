<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications\Fixtures;

use Flute\Core\Modules\Notifications\Services\NotificationBatchQueue;
use Flute\Core\Modules\Notifications\Services\NotificationService;

final class BatchAwareNotificationService extends NotificationService
{
    /** @var list<array{userIds: array, title: string, content: string}> */
    public array $syncInserts = [];

    public function __construct(
        private readonly NotificationBatchQueue $queue,
    ) {
    }

    public function insertTextNotificationsForUserIds(
        array $userIds,
        string $title,
        string $content,
        ?string $icon = null,
        ?string $url = null,
        ?array $extra = null,
    ): int {
        $this->syncInserts[] = ['userIds' => $userIds, 'title' => $title, 'content' => $content];

        return count($userIds);
    }

    protected function batchQueue(): NotificationBatchQueue
    {
        return $this->queue;
    }
}
