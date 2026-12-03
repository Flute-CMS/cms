<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Announcements\Support\AnnouncementSaver;
use Flute\Core\Database\Entities\Announcement;
use Flute\Tests\Support\FluteTestCase;

final class AnnouncementSaverUrlTest extends FluteTestCase
{
    public function test_the_button_leads_to_a_site_path_or_an_http_link_only(): void
    {
        require_once self::projectPath('tests/Support/translator_stub.php');
        require_once self::projectPath('tests/Support/localization_config_stub.php');
        $refused = static function (string $url): bool {
            $a = new Announcement();
            $a->text = 'Hello';
            $a->buttonUrl = $url;

            return isset(AnnouncementSaver::validate($a)['button_url']);
        };

        self::assertFalse($refused('/shop'));
        self::assertFalse($refused('https://example.test'));
        self::assertTrue($refused('//evil.example'));
        self::assertTrue($refused('/\\evil.example'));
        self::assertTrue($refused('javascript:alert(1)'));
    }

    public function test_the_second_button_and_the_whole_announcement_link_are_held_to_the_same_rule(): void
    {
        require_once self::projectPath('tests/Support/translator_stub.php');
        require_once self::projectPath('tests/Support/localization_config_stub.php');
        $a = new Announcement();
        $a->text = 'Hello';
        $a->secondaryButtonUrl = 'javascript:alert(1)';
        $a->url = '//evil.example';

        self::assertSame(['secondary_button_url', 'url'], array_keys(AnnouncementSaver::validate($a)));

        $a->secondaryButtonUrl = 'https://example.test/rules';
        $a->url = '/season';
        self::assertSame([], AnnouncementSaver::validate($a));
    }
}
