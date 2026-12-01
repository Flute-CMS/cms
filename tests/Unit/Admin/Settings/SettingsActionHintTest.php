<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Admin\Settings;

use Flute\Admin\UI\Settings\SettingsAction;
use PHPUnit\Framework\TestCase;

/** The line under an action button may be live: a closure is asked when the row is drawn, not when it is registered. */
final class SettingsActionHintTest extends TestCase
{
    public function test_a_closure_hint_is_read_only_when_shown(): void
    {
        $asked = 0;
        $action = new SettingsAction('check', 'label', 'button', self::class, help: static function () use (
            &$asked,
        ): string {
            $asked++;

            return 'used ' . $asked;
        });

        self::assertSame(0, $asked);
        self::assertSame('used 1', $action->hint());
        self::assertSame(
            'plain',
            ( new SettingsAction('check', 'label', 'button', self::class, help: 'plain') )->hint(),
        );
    }
}
