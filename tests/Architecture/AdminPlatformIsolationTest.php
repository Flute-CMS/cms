<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * The legacy Admin Platform namespace is frozen; core code must not depend on it.
 */
final class AdminPlatformIsolationTest extends FluteTestCase
{
    /**
     * Deprecated class_alias() shims so third-party modules keep resolving; no real logic.
     */
    private const ALLOWED_SHIMS = [
        'app/Core/Modules/Admin/Services/TableExportService.php',
    ];

    public function test_no_core_code_outside_platform_depends_on_platform(): void
    {
        $platformPrefix = self::projectPath('app/Core/Modules/Admin/Platform') . DIRECTORY_SEPARATOR;
        $offenders = [];

        foreach (ProjectFiles::under(self::projectPath('app/Core')) as $file) {
            $path = str_replace('\\', '/', $file);

            if (
                !str_ends_with($path, '.php')
                || str_ends_with($path, '.blade.php')
                || str_starts_with($path, str_replace('\\', '/', $platformPrefix))
                // admin:: is one view root, so legacy-only partials may live outside Platform/.
                || preg_match('#/(views|lang)/#', $path)
            ) {
                continue;
            }

            $relative = substr($path, strlen(self::projectPath('')) + 1);
            if (in_array($relative, self::ALLOWED_SHIMS, true)) {
                continue;
            }

            $contents = (string) file_get_contents($path);
            foreach (['use Flute\\Admin\\Platform\\', 'Flute\\Admin\\Platform\\'] as $needle) {
                foreach (explode("\n", $contents) as $line) {
                    $trimmed = ltrim($line);
                    // Docblock/comment prose (`* {@see \Flute\Admin\Platform\X}`, `// ...`) is allowed.
                    if (str_starts_with($trimmed, '*') || str_starts_with($trimmed, '//')) {
                        continue;
                    }

                    if (str_contains($line, $needle)) {
                        $offenders[] = $relative . ': ' . trim($line);

                        break 2;
                    }
                }
            }
        }

        self::assertSame(
            [],
            $offenders,
            "Core code outside app/Core/Modules/Admin/Platform must not reference Flute\\Admin\\Platform\\*:\n"
                . implode("\n", $offenders),
        );
    }
}
