<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class SchemaComponentTypesTest extends FluteTestCase
{
    /** Rows their parent draws from props: they never reach the renderer on their own. */
    private const DRAWN_BY_PARENT = ['attention-row', 'feed-row', 'stat-cell', 'settings-section'];

    public function test_every_schema_component_type_has_a_view(): void
    {
        $views = self::projectPath('app/Core/Modules/Admin/Resources/views/ui/schema');
        $unknown = [];

        foreach (['app/Core', 'app/Modules'] as $root) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(self::projectPath($root), RecursiveDirectoryIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/vendor/')) {
                    continue;
                }
                preg_match_all(
                    "/Component::make\(\s*'([a-z-]+)'/",
                    (string) file_get_contents($file->getPathname()),
                    $m,
                );
                foreach (array_unique($m[1]) as $type) {
                    if (!in_array($type, self::DRAWN_BY_PARENT, true) && !is_file("{$views}/{$type}.blade.php")) {
                        $unknown[] = $type . ' in ' . substr($file->getPathname(), strlen(self::projectPath('')));
                    }
                }
            }
        }

        self::assertSame([], $unknown, 'a schema type without admin::ui.schema.<type> answers 500 when drawn');
    }
}
