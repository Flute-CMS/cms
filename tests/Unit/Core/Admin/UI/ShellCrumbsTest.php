<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Shell\ShellCrumbs;
use PHPUnit\Framework\TestCase;

final class ShellCrumbsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once BASE_PATH . 'tests/Support/translator_stub.php';
    }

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

    public function test_no_level_links_to_the_page_on_screen(): void
    {
        $groups = [[
            'key' => 'servers',
            'label' => 'Servers',
            'items' => [[
                'href' => '/admin/example/first',
                'label' => 'Example',
                'tabs' => [['href' => '/admin/example/second']],
            ]],
        ]];

        self::assertSame(
            [['label' => 'Example', 'href' => null], ['label' => 'First', 'href' => null]],
            ShellCrumbs::trail($groups, '/admin/example/first', null, 'First'),
        );
        self::assertSame(
            [['label' => 'Example', 'href' => '/admin/example/first'], ['label' => 'First', 'href' => null]],
            ShellCrumbs::trail($groups, '/admin/example/first?page=2', null, 'First'),
        );
    }
}
