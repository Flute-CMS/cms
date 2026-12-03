<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Events;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/** Every place in the core that writes a block or lifts one announces it, so a listener never misses a path. */
final class UserBlockAnnouncedTest extends FluteTestCase
{
    public function test_each_writer_of_a_user_block_announces_it(): void
    {
        $writers = [];
        foreach (ProjectFiles::under(self::projectPath('app/Core')) as $file) {
            $code = (string) file_get_contents($file);
            if (str_contains($code, 'new UserBlock()') || preg_match('/\$block->isActive\s*=\s*false/', $code) === 1) {
                $writers[] = $file;
                self::assertStringContainsString('UserBlockChangedEvent::announce(', $code, $file);
            }
        }
        self::assertGreaterThanOrEqual(3, count($writers));
    }
}
