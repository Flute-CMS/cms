<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Queue;

use Flute\Core\Modules\Notifications\Services\NotificationBatchQueue;
use Flute\Core\Modules\Notifications\Services\NotificationService;
use Flute\Core\Queue\Jobs\BatchNotificationJob;
use Flute\Tests\Support\FluteTestCase;

final class BatchNotificationJobTest extends FluteTestCase
{
    public function test_inserts_only_users_without_recent_identical_notification(): void
    {
        $batchQueue = $this->createMock(NotificationBatchQueue::class);
        $batchQueue
            ->expects(self::once())
            ->method('filterUserIdsWithoutRecentDuplicate')
            ->with([1, 2, 3], 'Title', 'Body')
            ->willReturn([3]);

        $notifications = $this->createMock(NotificationService::class);
        $notifications
            ->expects(self::once())
            ->method('insertTextNotificationsForUserIds')
            ->with([3], 'Title', 'Body', 'ph.bell', '/go')
            ->willReturn(1);

        $job = new BatchNotificationJob($notifications, $batchQueue);
        $job->handle([
            'user_ids' => [1, 2, 3],
            'title' => 'Title',
            'content' => 'Body',
            'icon' => 'ph.bell',
            'url' => '/go',
        ]);
    }

    public function test_skips_insert_entirely_when_every_user_already_notified(): void
    {
        $batchQueue = $this->createMock(NotificationBatchQueue::class);
        $batchQueue->expects(self::once())->method('filterUserIdsWithoutRecentDuplicate')->willReturn([]);

        $notifications = $this->createMock(NotificationService::class);
        $notifications->expects(self::never())->method('insertTextNotificationsForUserIds');

        $job = new BatchNotificationJob($notifications, $batchQueue);
        $job->handle([
            'user_ids' => [1, 2],
            'title' => 'Title',
            'content' => 'Body',
        ]);
    }

    public function test_malformed_payload_is_a_noop(): void
    {
        $batchQueue = $this->createMock(NotificationBatchQueue::class);
        $batchQueue->expects(self::never())->method('filterUserIdsWithoutRecentDuplicate');

        $notifications = $this->createMock(NotificationService::class);
        $notifications->expects(self::never())->method('insertTextNotificationsForUserIds');

        $job = new BatchNotificationJob($notifications, $batchQueue);

        $job->handle([]);
        $job->handle(['user_ids' => 'not-an-array', 'title' => 'T', 'content' => 'C']);
        $job->handle(['user_ids' => [1], 'title' => '', 'content' => 'C']);
        $job->handle(['user_ids' => [1], 'title' => 'T', 'content' => ['nested']]);
    }
}
