<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\AboutSystem\Support\AboutDiagnostics;
use Flute\Core\App;
use PHPUnit\Framework\TestCase;

final class AboutDiagnosticsTest extends TestCase
{
    public function test_the_block_is_six_lines_with_modules_sorted_by_name(): void
    {
        $text = AboutDiagnostics::format([
            'server' => 'FrankenPHP',
            'database' => 'MariaDB 10.11.6',
            'os' => 'Linux 6.10 (Docker)',
            'theme' => 'Standard 2.0.0',
            'modules' => ['example 1.10.0', 'Beta 2.0.0', 'Alpha 1.2.3'],
            'cache' => 'redis',
            'debug' => true,
        ]);

        self::assertSame(
            implode("\n", [
                'Flute ' . App::VERSION,
                'PHP ' . PHP_VERSION . ', FrankenPHP, MariaDB 10.11.6',
                'OS: Linux 6.10 (Docker)',
                'Theme: Standard 2.0.0',
                'Modules: Alpha 1.2.3, Beta 2.0.0, example 1.10.0',
                'Cache: redis, Debug: on',
            ]),
            $text,
        );
    }

    public function test_no_active_modules_and_debug_off_read_plainly(): void
    {
        $text = AboutDiagnostics::format([
            'server' => 'Apache',
            'database' => 'MySQL 8.0.36',
            'os' => 'Linux',
            'theme' => 'Standard 2.0.0',
            'modules' => [],
            'cache' => 'file',
            'debug' => false,
        ]);

        self::assertStringContainsString("\nModules: none\n", $text);
        self::assertStringEndsWith('Cache: file, Debug: off', $text);
    }
}
