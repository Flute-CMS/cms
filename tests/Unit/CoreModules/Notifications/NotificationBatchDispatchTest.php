<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Notifications\Fixtures\BatchAwareNotificationService;
use Flute\Tests\Unit\CoreModules\Notifications\Fixtures\RecordingNotificationBatchQueue;

final class NotificationBatchDispatchTest extends FluteTestCase
{
    public function test_small_broadcast_stays_synchronous_even_with_queue_available(): void
    {
        $queue = new RecordingNotificationBatchQueue(available: true);
        $service = new BatchAwareNotificationService($queue);

        $userIds = range(1, 100);

        self::assertSame(100, $service->createTextNotificationsForUserIds($userIds, 'T', 'C'));
        self::assertSame([], $queue->pushedPayloads);
        self::assertCount(1, $service->syncInserts);
        self::assertSame($userIds, $service->syncInserts[0]['userIds']);
    }

    public function test_large_broadcast_without_queue_stays_synchronous(): void
    {
        $queue = new RecordingNotificationBatchQueue(available: false);
        $service = new BatchAwareNotificationService($queue);

        $userIds = range(1, 101);

        self::assertSame(101, $service->createTextNotificationsForUserIds($userIds, 'T', 'C'));
        self::assertSame([], $queue->pushedPayloads);
        self::assertCount(1, $service->syncInserts);
        self::assertSame($userIds, $service->syncInserts[0]['userIds']);
    }

    public function test_large_broadcast_with_queue_pushes_one_job_per_chunk(): void
    {
        $queue = new RecordingNotificationBatchQueue(available: true);
        $service = new BatchAwareNotificationService($queue);

        $userIds = range(1, 1200);

        self::assertSame(1200, $service->createTextNotificationsForUserIds(
            $userIds,
            'Title',
            'Body',
            'ph.bell',
            '/go',
        ));

        self::assertSame([], $service->syncInserts);
        self::assertCount(3, $queue->pushedPayloads);
        self::assertSame(range(1, 500), $queue->pushedPayloads[0]['user_ids']);
        self::assertSame(range(501, 1000), $queue->pushedPayloads[1]['user_ids']);
        self::assertSame(range(1001, 1200), $queue->pushedPayloads[2]['user_ids']);

        foreach ($queue->pushedPayloads as $payload) {
            self::assertSame('Title', $payload['title']);
            self::assertSame('Body', $payload['content']);
            self::assertSame('ph.bell', $payload['icon']);
            self::assertSame('/go', $payload['url']);
        }
    }

    public function test_threshold_compares_normalized_unique_ids_not_raw_input(): void
    {
        $queue = new RecordingNotificationBatchQueue(available: true);
        $service = new BatchAwareNotificationService($queue);

        // 200 raw entries but only 100 unique valid ids -> synchronous path.
        $userIds = array_merge(range(1, 100), array_map('strval', range(1, 100)));

        self::assertSame(100, $service->createTextNotificationsForUserIds($userIds, 'T', 'C'));
        self::assertSame([], $queue->pushedPayloads);
        self::assertCount(1, $service->syncInserts);
    }
}
