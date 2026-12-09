<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Renderer\LiveRefresh;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use PHPUnit\Framework\TestCase;

final class LiveRefreshTest extends TestCase
{
    private const INNER = '<div data-studio-component="x"><ul data-lx-live="30s"><li>a</li></ul></div>';

    public function test_a_public_block_polls_its_own_published_fragment(): void
    {
        $attrs = LiveRefresh::attributes(self::INNER, [], self::ctx('page/12'), 's_ab12');

        self::assertStringContainsString(' hx-get="/_sections/live/page/12/s_ab12"', $attrs);
        self::assertStringContainsString('hx-trigger="every 30s" data-poll-awake="view idle"', $attrs);
        self::assertStringContainsString('hx-target="this" hx-swap="outerHTML"', $attrs);
        self::assertStringContainsString('hx-select="[data-fs-id=\'s_ab12\']"', $attrs);
        self::assertStringContainsString(
            'hx-disinherit="*"',
            $attrs,
            'a link inside the block must not take the poll\'s select',
        );
    }

    public function test_the_editor_and_a_render_without_an_address_stay_inert(): void
    {
        self::assertSame('', LiveRefresh::attributes(
            self::INNER,
            [],
            self::ctx('page/12', SectionContext::MODE_PREVIEW),
            's_1',
        ));
        self::assertSame('', LiveRefresh::attributes(self::INNER, [], self::ctx(null), 's_1'));
        self::assertSame('', LiveRefresh::attributes(self::INNER, [], self::ctx('page/12'), ''));
    }

    public function test_only_a_whitelisted_interval_of_the_block_itself_counts(): void
    {
        $ctx = self::ctx('zone/shell.header');

        foreach (['1s', '30', '30s onload=x', '', '{{meta}}'] as $bad) {
            self::assertSame(
                '',
                LiveRefresh::attributes('<p data-lx-live="' . $bad . '">x</p>', [], $ctx, 's_1'),
                $bad,
            );
        }

        // a container does not poll for the live block it holds
        $child = '<section data-fs-id="c">' . self::INNER . '</section>';
        self::assertSame('', LiveRefresh::attributes(
            '<div class="row">' . $child . '</div>',
            [['html' => $child]],
            $ctx,
            's_1',
        ));
        self::assertStringContainsString('every 5m"', LiveRefresh::attributes(
            '<div data-lx-live="5m">' . $child . '</div>',
            [['html' => $child]],
            $ctx,
            's_1',
        ));
    }

    private static function ctx(?string $document, string $mode = SectionContext::MODE_PUBLIC): SectionContext
    {
        return new SectionContext($mode, document: $document);
    }
}
