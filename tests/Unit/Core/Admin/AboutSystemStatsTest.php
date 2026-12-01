<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\AboutSystem\Helpers\AboutSystemHelper;
use Flute\Tests\Support\FluteTestCase;

final class AboutSystemStatsTest extends FluteTestCase
{
    public function test_an_empty_size_is_zero_bytes(): void
    {
        self::assertSame(0, AboutSystemHelper::convertToBytes(''));
        self::assertSame(2 * 1024 * 1024, AboutSystemHelper::convertToBytes('2M'));
    }

    public function test_unlimited_memory_reports_zero_percent_instead_of_negative(): void
    {
        $limit = (string) ini_get('memory_limit');
        ini_set('memory_limit', '-1');

        try {
            $health = AboutSystemHelper::getSystemHealth();
        } finally {
            ini_set('memory_limit', $limit);
        }

        self::assertSame(0, $health['memory_usage']['percentage']);
    }

    public function test_php_diagnostics_report_the_loader_and_its_version(): void
    {
        $php = AboutSystemHelper::getPhpInfo();
        $version = phpversion('ionCube Loader');
        self::assertSame(extension_loaded('ionCube Loader'), $php['ioncube_loaded']);
        self::assertSame($version === false ? null : $version, $php['ioncube_version']);
    }
}
