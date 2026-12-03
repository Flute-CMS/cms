<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastRecipientResolver;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Flute\Tests\Support\FluteTestCase;

/**
 * Edge cases of the notification helpers, tested directly on their collaborators.
 */
final class NotificationScreenEdgeCasesTest extends FluteTestCase
{
    public function test_broadcast_extract_ids_ignores_malformed_db_rows(): void
    {
        $resolver = new BroadcastRecipientResolver();

        self::assertSame(
            [7, 8],
            $resolver->extractIds([
                ['id' => 7],
                ['id' => '8'],
                ['id' => '9abc'],
                ['id' => ['10']],
                ['id' => true],
                ['id' => 0],
                ['missing' => 11],
            ], 'id'),
        );
    }

    public function test_template_button_extraction_rejects_malformed_components(): void
    {
        $dispatcher = new NotificationChannelDispatcher();

        self::assertSame(
            [],
            $dispatcher->extractButtons([
                ['type' => 'actions', 'buttons' => 'javascript:alert(1)'],
            ]),
        );

        self::assertSame(
            [['label' => 'Open', 'url' => '/profile', 'type' => 'primary']],
            $dispatcher->extractButtons([
                ['type' => 'text', 'buttons' => [['ignored' => true]]],
                [
                    'type' => 'actions',
                    'buttons' => [
                        ['label' => 'Open', 'url' => '/profile', 'type' => 'primary'],
                    ],
                ],
            ]),
        );
    }
}
