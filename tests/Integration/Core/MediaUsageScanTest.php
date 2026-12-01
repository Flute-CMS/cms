<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Support\Media\MediaUsage;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MediaUsageScanTest extends IntegrationTestCase
{
    private const TABLE = 'media_usage_probe';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();

        db()->execute('DROP TABLE IF EXISTS ' . db()->getPrefix() . self::TABLE);
        db()->execute('CREATE TABLE ' . db()->getPrefix() . self::TABLE . ' (id INT PRIMARY KEY, body TEXT)');
    }

    protected function tearDown(): void
    {
        db()->execute('DROP TABLE IF EXISTS ' . db()->getPrefix() . self::TABLE);

        parent::tearDown();
    }

    public function test_a_fresh_check_finds_a_reference_past_the_row_cap(): void
    {
        $rows = [];
        for ($i = 1; $i <= 5001; $i++) {
            $rows[] = [$i, '<img src="/assets/uploads/filler-' . $i . '.png">'];
        }
        $rows[] = [5002, '<img src="/assets/uploads/target.png">'];

        foreach (array_chunk($rows, 1000) as $chunk) {
            $insert = db()->insert(self::TABLE)->columns(['id', 'body']);
            foreach ($chunk as $row) {
                $insert->values($row);
            }
            $insert->run();
        }

        $usage = new MediaUsage(sys_get_temp_dir() . '/flute-no-config', db());

        self::assertSame([self::TABLE], $usage->of('target.png', true));
    }
}
