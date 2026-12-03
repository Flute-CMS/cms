<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Tests\Support\FluteTestCase;

final class ThemeScriptChunksTest extends FluteTestCase
{
    private const THEME = 'app/Themes/standard/';

    private const RUNTIME_PARTIAL = 'views/layouts/partials/runtime-scripts.blade.php';

    public function test_the_runtime_partial_lists_every_runtime_script_but_the_early_nav_marker(): void
    {
        $listed = $this->runtimeList();
        $onDisk = array_map(
            static fn(string $file): string => basename($file, '.js'),
            glob(self::projectPath(self::THEME . 'assets/scripts/runtime/*.js')) ?: [],
        );
        $onDisk = array_values(array_diff($onDisk, ['nav-active']));
        sort($onDisk);
        $sorted = $listed;
        sort($sorted);

        self::assertSame($onDisk, $sorted);
        self::assertSame('app', $listed[count($listed) - 1]);
    }

    public function test_runtime_chunks_load_before_their_entry_points(): void
    {
        $listed = array_flip($this->runtimeList());

        foreach ([
            'notifications' => ['notifications-lists', 'notifications-surfaces', 'notifications-state'],
            'ui-state' => ['ui-state-dom', 'ui-state-theme', 'ui-state-confirm'],
            'ui-state-theme' => ['ui-state-dom'],
            'ui-state-confirm' => ['ui-state-dom'],
            'navigation' => ['navigation-profile', 'navigation-priority'],
        ] as $entry => $chunks) {
            foreach ($chunks as $chunk) {
                self::assertLessThan($listed[$entry], $listed[$chunk], $chunk . ' must load before ' . $entry);
            }
        }
    }

    public function test_both_layouts_load_the_runtime_only_through_the_partial(): void
    {
        foreach (['views/layouts/partials/scripts.blade.php', 'views/layouts/error.blade.php'] as $layout) {
            $source = $this->source($layout);

            self::assertSame(1, substr_count($source, "@include('flute::layouts.partials.runtime-scripts'"), $layout);
            preg_match_all('#assets/scripts/runtime/([a-z0-9-]+)\.js#', $source, $found);
            self::assertSame(['nav-active'], array_values(array_unique($found[1])), $layout);
        }
    }

    public function test_split_widget_and_editor_chunks_load_before_their_classes(): void
    {
        $scripts = $this->source('views/layouts/partials/scripts.blade.php');
        $loader = $this->source('views/layouts/partials/asset-loader.blade.php');

        foreach ([
            [$scripts, 'ui/steps-kit.js',             'ui/steps.js'],
            [$scripts, 'ui/file-upload-render.js',    'ui/file-upload.js'],
            [$loader,  'richtext/bubble-position.js', 'richtext/bubble-menu.js'],
            [$loader,  'richtext/table-menus.js',     'richtext/table-controls.js'],
        ] as [$source, $chunk, $entry]) {
            $at = strpos($source, "assets/scripts/{$chunk}'");
            $entryAt = strpos($source, "assets/scripts/{$entry}'");

            self::assertIsInt($at, $chunk);
            self::assertIsInt($entryAt, $entry);
            self::assertLessThan($entryAt, $at, $chunk . ' must load before ' . $entry);
        }
    }

    /** @return list<string> runtime script names in the order the partial loads them */
    private function runtimeList(): array
    {
        $source = $this->source(self::RUNTIME_PARTIAL);
        self::assertSame(1, preg_match('#\[\s*(\'[a-z0-9-]+\'[^\]]*)\]#', $source, $list));
        preg_match_all("#'([a-z0-9-]+)'#", $list[1], $names);

        return $names[1];
    }

    private function source(string $relative): string
    {
        $source = file_get_contents(self::projectPath(self::THEME . $relative));
        self::assertIsString($source, $relative);

        return $source;
    }
}
