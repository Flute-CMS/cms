<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\NotificationTemplates\Forms\NotificationTemplateForm;
use PHPUnit\Framework\TestCase;

final class NotificationTemplateVariableSpellingTest extends TestCase
{
    public function test_a_known_variable_written_with_a_colon_is_shown_in_braces(): void
    {
        self::assertSame('{player} joined «{team}» at 10:30, :other', NotificationTemplateForm::braced(':player joined «:team» at 10:30, :other', [
            'player',
            'team',
        ]));
        self::assertSame(':players', NotificationTemplateForm::braced(':players', ['player']));
        self::assertSame(':player', NotificationTemplateForm::braced(':player', []));
    }
}
