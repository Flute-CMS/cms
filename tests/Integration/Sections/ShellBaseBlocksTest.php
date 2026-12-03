<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellLogo;
use Flute\Core\Modules\Studio\Shell\Blocks\ShellWidgets;
use Flute\Core\Modules\Studio\Shell\NavItems;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\ShellParity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShellBaseBlocksTest extends IntegrationTestCase
{
    use ShellParity;

    public static function logoVariants(): array
    {
        return [['default'], ['strip'], ['sidebar'], ['footer']];
    }

    #[DataProvider('logoVariants')]
    public function test_logo_template_matches_view(string $variant): void
    {
        [$blade, $template] = $this->renderBoth($this->bootApp('/'), ShellLogo::class, $variant);

        self::assertShellParity($blade, $template, ShellLogo::class);
    }

    public function test_widgets_renders_module_stacks(): void
    {
        $app = $this->bootApp('/');
        // No flushSectionPushes(): composer('*') passes pending pushes to every view as $sections.
        template()->prependToSection('navbar-logo', '<span class="probe-widget">W</span>');

        [$blade, $template] = $this->renderBoth($app, ShellWidgets::class, 'default', ['slot' => 'logo']);

        self::assertStringContainsString('<div class="navbar__widgets" data-navbar-widget>', $blade);
        self::assertStringContainsString('probe-widget', $template);
    }

    public function test_shell_fields_and_meta(): void
    {
        $this->bootApp('/');
        $keys = array_map(static fn($f) => $f->key(), ShellLogo::fields());

        self::assertSame(['region', 'show'], $keys);
        self::assertSame('shell', ShellLogo::meta()->category);
        self::assertSame([], ShellLogo::axes());
        self::assertFalse(BlockCatalog::offered(ShellLogo::class));
        app(DocumentNormalizer::class)->normalizeZone([
            'version' => 3,
            'sections' => [[
                'id' => 'x1',
                'type' => 'shell.logo',
                'variant' => 'strip',
                'settings' => ['region' => 'start', 'show' => 'header.layout=side'],
            ]],
        ]);
    }

    public function test_nav_items_rows_carry_every_key(): void
    {
        $this->bootApp('/');
        $rows = NavItems::tree([[
            'id' => 1,
            'title' => 'A',
            'url' => '/a',
            'icon' => '',
            'new_tab' => false,
            'description' => '',
            'children' => [[
                'id' => 2,
                'title' => 'B',
                'url' => '/b',
                'icon' => '',
                'new_tab' => true,
                'children' => [],
            ]],
        ]]);

        $keys = array_keys($rows[0]);
        sort($keys);
        $childKeys = array_keys($rows[0]['children'][0]);
        sort($childKeys);
        self::assertSame($keys, $childKeys);
        self::assertSame('1', $rows[0]['has_children']);
        self::assertSame('_blank', $rows[0]['children'][0]['target']);
    }
}
