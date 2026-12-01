<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EntryOrderTest extends FluteTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function entries(): iterable
    {
        yield 'public/index.php' => ['public/index.php', "require_once \$basePath . 'bootstrap/"];
        yield 'flute' => ['flute', "require_once BASE_PATH . 'bootstrap/"];
        yield 'index.php' => ['index.php', '$canBridge'];
    }

    #[DataProvider('entries')]
    public function test_journal_check_precedes_bootstrap(string $file, string $firstLoad): void
    {
        $source = (string) file_get_contents(self::projectPath($file));
        $check = strpos($source, "storage/app/update/journal.json'");
        $load = strpos($source, $firstLoad);

        self::assertIsInt($check, $file . ' reads the update journal');
        self::assertIsInt($load);
        self::assertLessThan($load, $check, $file . ' reads the journal before it loads anything the update renames');

        $block = substr($source, $check, $load - $check);
        foreach (['match (', 'match(', 'fn(', 'fn (', '?->'] as $syntax) {
            self::assertStringNotContainsString($syntax, $block, 'the entry block stays PHP-7-parseable');
        }
        foreach (['switch', 'migrate', 'verify', 'finish', 'rollback', 'stuck'] as $phase) {
            self::assertStringContainsString("'{$phase}'", $block, $file . ' holds the site in every phase');
        }
    }
}
