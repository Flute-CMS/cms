<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Legacy Yoyo (Clickfwd Yoyo) is compat-only; core UI runs on the native Wire surfaces.
 *
 * Fails on any NEW Clickfwd Yoyo import under app/Core outside the allow-list; extending it is deliberate.
 */
final class YoyoConfinementTest extends FluteTestCase
{
    /**
     * Core files allowed to reference Clickfwd Yoyo (repo-relative); keep sorted, each with a reason.
     */
    private const ALLOWED = [
        // Platform (Screen) is frozen legacy admin UI — explicitly out of scope for
        // the native-Wire migration.
        'app/Core/Modules/Admin/Platform/Screen.php',

        // Admin shell chrome loads the Yoyo client runtime, but ONLY inside
        // `@if (!empty($legacyScreen))` — the Platform/Screen render path.
        'app/Core/Modules/Admin/Resources/views/ui/shell-chrome.blade.php',

        // The compat base class third-party FluteComponents extend, and its interface.
        'app/Core/Support/FluteComponent.php',
        'app/Core/Contracts/FluteComponentInterface.php',

        // Engine wiring that boots/dispatches Yoyo itself (needed as long as any
        // Yoyo component — Platform or a module's — can run).
        'app/Core/Template/Template.php',
        'app/Core/Template/Controllers/YoyoController.php',
        'app/Core/Support/AbstractServiceProvider.php',
        'app/Core/Template/Concerns/TemplateCore/HandlesBladeSetup.php',
        'app/Core/Support/Concerns/HandlesModuleAssets.php',
        'app/Core/Http/ExceptionHandler.php',
        'app/Core/Router/Concerns/HandlesRouteDispatch.php',
    ];

    public function test_no_new_clickfwd_yoyo_import_outside_the_allow_list(): void
    {
        $offenders = [];

        foreach (ProjectFiles::under(self::projectPath('app/Core')) as $file) {
            $path = str_replace('\\', '/', $file);
            if (!str_ends_with($path, '.php')) {
                continue;
            }

            $relative = substr($path, strlen(self::projectPath('')) + 1);
            if (in_array($relative, self::ALLOWED, true)) {
                continue;
            }

            if (str_contains((string) file_get_contents($path), 'Clickfwd\\Yoyo')) {
                $offenders[] = $relative;
            }
        }

        self::assertSame(
            [],
            $offenders,
            "These app/Core files reference Clickfwd\\Yoyo but are not in YoyoConfinementTest::ALLOWED:\n"
            . implode("\n", $offenders)
            . "\nCore UI must use app/Core/Wire (see app/Core/Modules/Auth/Wire/* for the pattern) instead of Yoyo. "
            . 'If this is genuinely new compat surface, add it to ALLOWED with a reason.',
        );
    }

    public function test_allow_list_entries_still_exist(): void
    {
        $missing = [];
        foreach (self::ALLOWED as $relative) {
            if (!is_file(self::projectPath($relative))) {
                $missing[] = $relative;
            }
        }

        self::assertSame(
            [],
            $missing,
            "YoyoConfinementTest::ALLOWED lists files that no longer exist:\n" . implode("\n", $missing),
        );
    }
}
