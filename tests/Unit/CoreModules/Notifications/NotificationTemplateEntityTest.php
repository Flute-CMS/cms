<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Tests\Support\FluteTestCase;

final class NotificationTemplateEntityTest extends FluteTestCase
{
    public function test_json_backed_arrays_return_empty_for_absent_values(): void
    {
        // Corrupt or absent JSON reads as []: the accessors must never leak a string.
        $template = new NotificationTemplate();

        $template->variables = null;
        $template->components = null;
        $template->original_data = null;

        self::assertSame([], $template->getVariables());
        self::assertSame([], $template->getComponents());
        self::assertSame([], $template->getOriginalData());
    }

    public function test_channels_are_a_unique_non_empty_string_list(): void
    {
        $template = new NotificationTemplate();

        $template->setChannels([
            'email',
            'inapp',
            'email',
            '',
            123,
            ['push'],
            'push',
        ]);

        self::assertSame(['email', 'inapp', 'push'], $template->getChannels());
        self::assertTrue($template->hasChannel('email'));
        self::assertFalse($template->hasChannel('telegram'));
    }

    public function test_malformed_stored_channels_fallback_to_default_inapp_only(): void
    {
        $template = new NotificationTemplate();

        $template->channels = ['email' => true, 'inapp' => false];

        self::assertSame([], $template->getChannels());
        self::assertTrue($template->hasChannel('inapp'));
        self::assertFalse($template->hasChannel('email'));

        $template->channels = [['nested'], true, 'email', 'email'];

        self::assertSame(['email'], $template->getChannels());
        self::assertTrue($template->hasChannel('email'));
        self::assertFalse($template->hasChannel('inapp'));
    }
}
