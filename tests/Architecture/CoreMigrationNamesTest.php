<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Core\Database\CoreMigrations;
use Flute\Tests\Support\FluteTestCase;

final class CoreMigrationNamesTest extends FluteTestCase
{
    private const RELEASED_TAG = 'v2.0.0';

    public function test_names_never_change(): void
    {
        $names = array_map(basename(...), glob(self::projectPath(CoreMigrations::DIR) . '/*.php') ?: []);
        self::assertNotSame([], $names);

        foreach ($names as $name) {
            self::assertMatchesRegularExpression('/^\d{8}\.\d{6}_\d+_\d+_[a-z0-9_]+\.php$/', $name);
        }

        // The migrations table keys on the file name: a released name that disappears runs again under the new one.
        $released = $this->git(
            'ls-tree',
            '-r',
            '--name-only',
            self::RELEASED_TAG,
            '--',
            CoreMigrations::DIR,
            CoreMigrations::SITE_DIR,
        );
        self::assertSame([], array_values(array_diff(array_map(basename(...), $released), $names)));
    }

    public function test_core_migrations_are_not_committed_into_the_site_directory(): void
    {
        self::assertSame(
            [],
            $this->git('ls-files', '--', CoreMigrations::SITE_DIR),
            'Move generated core migrations to ' . CoreMigrations::DIR . ': a release ships only that directory.',
        );
    }

    /** @return list<string> output lines; none when git, the checkout or the ref is absent */
    private function git(string ...$args): array
    {
        $command =
            'git -C ' . escapeshellarg(self::projectPath()) . ' ' . implode(' ', array_map(escapeshellarg(...), $args));
        exec($command . ' 2>/dev/null', $lines, $code);

        return $code === 0 ? array_values(array_filter($lines)) : [];
    }
}
