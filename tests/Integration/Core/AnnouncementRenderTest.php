<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementSnapshot;
use Flute\Core\Modules\Announcements\Services\AnnouncementView;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AnnouncementRenderTest extends IntegrationTestCase
{
    public function test_the_bar_and_the_popup_draw_both_buttons_with_their_style_icon_and_tab(): void
    {
        $this->bootApp('/');
        $a = self::announcement([
            'icon' => 'sl.linear.stars',
            'url' => '/season',
            'buttonLabel' => 'Read',
            'buttonUrl' => '/season',
            'buttonIcon' => 'sl.linear.arrow-right',
            'secondaryButtonLabel' => 'Rules',
            'secondaryButtonUrl' => 'https://example.test/rules',
            'secondaryButtonStyle' => 'link',
            'secondaryButtonNewTab' => true,
        ]);

        foreach (['bar', 'popup'] as $type) {
            $a->type = $type;
            $html = self::render($a);

            self::assertSame(2, preg_match_all('~<a class="site-announce__button[^"]*"~', $html), $type);
            self::assertMatchesRegularExpression(
                '~<a class="site-announce__button site-announce__button--primary[^"]*"\s+href="[^"]*/season"\s*>\s*<svg~',
                $html,
            );
            self::assertMatchesRegularExpression(
                '~<a class="site-announce__button site-announce__button--link[^"]*"\s+href="https://example\.test/rules"\s+target="_blank" rel="noopener"\s*>~',
                $html,
            );
            self::assertStringContainsString('<span>Rules</span>', $html);
            self::assertMatchesRegularExpression(
                '~<svg class="site-announce(-popup)?__icon"~',
                $html,
                'the announcement icon shows without an image',
            );
            self::assertStringNotContainsString('site-announce--linked', $html, 'buttons win over the whole link');
        }
    }

    public function test_without_buttons_the_whole_bar_is_the_link_and_a_bad_address_draws_nothing(): void
    {
        $this->bootApp('/');
        $a = self::announcement(['url' => '/season', 'buttonLabel' => 'Read', 'buttonUrl' => 'javascript:alert(1)']);

        $html = self::render($a);
        self::assertStringContainsString('site-announce--linked', $html);
        self::assertMatchesRegularExpression('~<a class="site-announce__body"\s+href="[^"]*/season"~', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('site-announce__button', $html);

        $a->type = 'popup';
        self::assertMatchesRegularExpression(
            '~<a class="site-announce-popup__text site-announce-popup__link" href="[^"]*/season"~',
            self::render($a),
        );

        $a->type = 'bar';
        $a->url = null;
        $html = self::render($a);
        self::assertStringNotContainsString('site-announce--linked', $html);
        self::assertStringContainsString('<p class="site-announce__body"', $html);
    }

    /** @param array<string, mixed> $props */
    private static function announcement(array $props): Announcement
    {
        $a = new Announcement();
        $a->id = 9;
        $a->status = 'published';
        $a->text = 'Season two is live';
        $a->dismissible = false;
        foreach ($props as $prop => $value) {
            $a->{$prop} = $value;
        }

        return $a;
    }

    private static function render(Announcement $a): string
    {
        return view('announcements::' . $a->type, [
            'a' => AnnouncementView::present(AnnouncementSnapshot::of($a)),
        ])->render();
    }
}
