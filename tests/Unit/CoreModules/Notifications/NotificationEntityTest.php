<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Core\Database\Entities\Notification;
use Flute\Tests\Support\FluteTestCase;

/**
 * getExtraData() is a passthrough: the JSON typecast decodes it, and corrupt JSON becomes [] there, not here.
 */
final class NotificationEntityTest extends FluteTestCase
{
    public function test_extra_data_round_trips_structured_payloads(): void
    {
        $notification = new Notification();

        $notification->setExtraData([
            'buttons' => [
                ['label' => 'Open', 'url' => '/profile'],
            ],
            'layout' => 'compact',
        ]);

        self::assertSame(
            [
                'buttons' => [
                    ['label' => 'Open', 'url' => '/profile'],
                ],
                'layout' => 'compact',
            ],
            $notification->getExtraData(),
        );
    }

    public function test_empty_extra_data_normalises_to_null(): void
    {
        $notification = new Notification();

        $notification->setExtraData([]);

        self::assertNull($notification->extra_data);
        self::assertNull($notification->getExtraData());
    }
}
