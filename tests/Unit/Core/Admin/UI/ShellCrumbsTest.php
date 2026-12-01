<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Shell\ShellCrumbs;
use PHPUnit\Framework\TestCase;

final class ShellCrumbsTest extends TestCase
{
    public function test_record_heading_is_the_first_h1_as_plain_text(): void
    {
        $html = '<a>Back</a><h1 class="sv-hero__title">  GL <span>Test</span>&amp; MC </h1><h1>Other</h1>';

        self::assertSame('GL Test& MC', ShellCrumbs::heading($html));
        self::assertNull(ShellCrumbs::heading('<h2>No page heading</h2>'));
        self::assertNull(ShellCrumbs::heading('<h1> </h1>'));
        self::assertSame('Mirage', ShellCrumbs::heading('<h1 data-wizard-heading>Pick a plugin</h1><h1>Mirage</h1>'));
    }

    public function test_a_page_parent_stands_before_the_page(): void
    {
        $trail = ShellCrumbs::trail([], '/admin/servers/database', 'Connect a plugin', null, [
            'label' => 'Mirage',
            'href' => '/admin/servers/1',
        ]);

        self::assertSame(
            [
                ['label' => 'Mirage', 'href' => '/admin/servers/1'],
                ['label' => 'Connect a plugin', 'href' => null],
            ],
            $trail,
        );
    }
}
