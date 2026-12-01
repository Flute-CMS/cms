<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Announcements\Support\AnnouncementSaver;
use Flute\Core\Database\Entities\Announcement;
use Flute\Tests\Support\FluteTestCase;

final class AnnouncementSaverTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once self::projectPath('tests/Support/translator_stub.php');
        require_once self::projectPath('tests/Support/localization_config_stub.php');
    }

    public function test_both_buttons_the_icon_and_the_link_are_saved(): void
    {
        $a = new Announcement();

        $errors = AnnouncementSaver::fill($a, [
            'text' => 'Season two',
            'icon' => 'sl.linear.stars',
            'url' => '/season',
            'button_label' => 'Read',
            'button_url' => '/season',
            'button_style' => 'link',
            'button_icon' => 'sl.linear.arrow-right',
            'button_new_tab' => '1',
            'secondary_button_label' => 'Rules',
            'secondary_button_url' => 'https://example.test/rules',
            'secondary_button_style' => 'primary',
            'secondary_button_new_tab' => '1',
        ]);

        self::assertSame([], $errors);
        self::assertSame('sl.linear.stars', $a->icon);
        self::assertSame('/season', $a->url);
        self::assertSame('link', $a->buttonStyle);
        self::assertSame('sl.linear.arrow-right', $a->buttonIcon);
        self::assertTrue($a->buttonNewTab);
        self::assertSame('Rules', $a->secondaryButtonLabel);
        self::assertSame('https://example.test/rules', $a->secondaryButtonUrl);
        self::assertSame('primary', $a->secondaryButtonStyle);
        self::assertTrue($a->secondaryButtonNewTab);
    }

    public function test_a_switch_turned_off_and_cleared_fields_are_saved_as_off_and_empty(): void
    {
        $a = new Announcement();
        $a->text = 'Hello';
        $a->buttonNewTab = true;
        $a->secondaryButtonNewTab = true;
        $a->icon = 'sl.linear.stars';
        $a->url = '/season';

        AnnouncementSaver::fill($a, [
            'button_new_tab' => '0',
            'secondary_button_new_tab' => '0',
            'icon' => '',
            'url' => ' ',
        ]);

        self::assertFalse($a->buttonNewTab);
        self::assertFalse($a->secondaryButtonNewTab);
        self::assertNull($a->icon);
        self::assertNull($a->url);
    }

    public function test_an_unknown_style_keeps_the_old_one_and_a_non_icon_is_refused(): void
    {
        $a = new Announcement();
        $a->text = 'Hello';

        $errors = AnnouncementSaver::fill($a, [
            'button_style' => 'neon',
            'icon' => '<svg onload="alert(1)"></svg>',
            'button_icon' => '../../etc/passwd',
            'secondary_button_icon' => 'ph.bold.discord-logo-bold',
        ]);

        self::assertSame('primary', $a->buttonStyle);
        self::assertSame(['icon', 'button_icon'], array_keys($errors));
    }
}
