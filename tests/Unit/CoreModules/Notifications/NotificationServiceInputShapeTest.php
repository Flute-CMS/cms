<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Notifications\Fixtures\ExposedNotificationService;

final class NotificationServiceInputShapeTest extends FluteTestCase
{
    public function test_bulk_recipient_normalization_rejects_malformed_ids(): void
    {
        $service = new ExposedNotificationService();

        self::assertSame(
            [1, 7, 12],
            $service->userIds([
                1,
                ' 7 ',
                '0012',
                '12abc',
                '1e3',
                '-5',
                '0',
                '',
                ['13'],
                new \stdClass(),
            ]),
        );
    }

    public function test_bulk_recipient_normalization_deduplicates_valid_ids(): void
    {
        $service = new ExposedNotificationService();

        self::assertSame([42, 99], $service->userIds(['42', 42, '00042', 99]));
    }
}
