<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\DocsCheck;

use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Files outside app/Modules must not name a module path or namespace; only placeholder names are allowed.
 */
final class NoModuleNamesInCoreTest extends FluteTestCase
{
    private const PLACEHOLDERS = [
        'Example',
        'MyMod',
        'MyFeature',
        'HelloWorld',
        'YourModule',
        'Guestbook',
        'Name',
        'Vendor',
        'X',
        'Other',
        'Alpha',
        'Beta',
        'Gamma',
        'Zzmenu',
    ];

    private const EXCLUDED = [
        'app/Modules',
        // Holds the platform's product slugs: data, not a dependency.
        'config/platform.php',
        'docs/superpowers',
        'storage/app',
        'tests/PHPStan/Fixtures',
        'tests/Unit/PHPStan/NoModuleReferenceInCoreRuleTest.php',
    ];

    public function test_core_files_name_no_module(): void
    {
        $root = self::root();
        $pattern = '(app/|^|[^/A-Za-z_.])Modules/[A-Z][A-Za-z0-9_]*|Flute\\\\+Modules\\\\+[A-Z][A-Za-z0-9_]*';

        $hits = array_filter(self::grep($root, ['-o', '-E', $pattern]), static function (string $line) use (
            $root,
        ): bool {
            $match = explode(':', $line, 3)[2] ?? '';
            preg_match('/([A-Za-z0-9_]+)$/', $match, $m);
            $name = $m[1] ?? '';
            // A bare `Modules/X` (no `app/`, no namespace) is how docs under app/Core name a core module or package.
            $bare = !str_contains($match, 'app/') && !str_contains($match, '\\');
            $core =
                $bare && glob($root . '/app/Core{,/*,/*/*,/*/*/*}/Modules/' . $name, GLOB_BRACE | GLOB_ONLYDIR) !== [];

            return !$core && !in_array($name, self::PLACEHOLDERS, true);
        });

        self::assertSame(
            [],
            array_values($hits),
            'Core names a module — describe the seam instead, or use `Example` as the placeholder.',
        );
    }

    /**
     * Installed module names: only compound names are checked, since one-word names are ordinary words.
     */
    #[Group('requires-modules')]
    public function test_core_files_name_no_installed_module_as_a_word(): void
    {
        $root = self::root();
        $words = [];
        foreach (glob($root . '/app/Modules/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if (preg_match('/^[A-Z][a-z0-9]+[A-Z]/', $name) === 1 && !in_array($name, self::PLACEHOLDERS, true)) {
                $words[] = $name;
                $words[] = strtolower($name);
            }
        }
        if ($words === []) {
            self::markTestSkipped('no installed module with a compound name');
        }

        self::assertSame(
            [],
            self::grep($root, [
                '-w',
                '-F',
                ...array_merge(...array_map(static fn(string $w): array => ['-e', $w], $words)),
            ]),
            'Core names an installed module — describe the seam instead, or use `Example` as the placeholder.',
        );
    }

    private static function root(): string
    {
        $root = dirname(__DIR__, 3);
        if (!file_exists($root . '/.git')) {
            self::markTestSkipped('not a git checkout');
        }

        return $root;
    }

    /**
     * @param list<string> $args
     * @return list<string> `path:line:match` outside the excluded paths, untracked files included
     */
    private static function grep(string $root, array $args): array
    {
        $command = 'git -C ' . escapeshellarg($root) . ' grep --untracked -I -n';
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg($arg);
        }
        $command .= ' -- .';
        foreach (self::EXCLUDED as $path) {
            $command .= ' ' . escapeshellarg(':(exclude)' . $path);
        }

        exec($command . ' 2>&1', $lines, $status);
        self::assertContains($status, [0, 1], implode("\n", $lines));

        return $lines;
    }
}
