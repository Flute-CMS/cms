<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\CachingViewFinder;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\TestCase;

final class CachingViewFinderMissTest extends TestCase
{
    public function test_a_view_created_after_a_miss_is_found_outside_production(): void
    {
        $dir = realpath(sys_get_temp_dir()) . '/flute-finder-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $finder = new CachingViewFinder(new Filesystem(), [$dir]);

        try {
            $finder->find('late');
            self::fail('The view does not exist yet.');
        } catch (\InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        file_put_contents($dir . '/late.blade.php', 'x');

        try {
            self::assertSame($dir . '/late.blade.php', $finder->find('late'));
        } finally {
            unlink($dir . '/late.blade.php');
            rmdir($dir);
        }
    }
}
