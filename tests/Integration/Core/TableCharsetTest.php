<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Support\TableCharset;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TableCharsetTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        $prefix = db()->getPrefix();
        db()->execute("DROP TABLE IF EXISTS `{$prefix}charset_child`, `{$prefix}charset_parent`");

        parent::tearDown();
    }

    public function test_tables_of_a_latin1_database_take_any_language_and_keep_their_rows(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        if (db()->getType() !== 'MySQL') {
            self::markTestSkipped('MySQL only.');
        }

        $prefix = db()->getPrefix();
        db()->execute(
            "CREATE TABLE `{$prefix}charset_parent` (code VARCHAR(255) UNIQUE, id INT PRIMARY KEY) ENGINE=InnoDB CHARSET latin1",
        );
        db()->execute("CREATE TABLE `{$prefix}charset_child` (parent_id INT, name VARCHAR(255),
            FOREIGN KEY (parent_id) REFERENCES `{$prefix}charset_parent` (id)) ENGINE=InnoDB CHARSET latin1");
        db()->insert('charset_parent')->values(['id' => 1, 'code' => 'café'])->run();
        db()->insert('charset_child')->values(['parent_id' => 1, 'name' => 'Zoë'])->run();

        TableCharset::repair(db());
        db()->insert('charset_child')->values(['parent_id' => 1, 'name' => 'სერვერი Глава 🎮'])->run();

        self::assertSame(
            ['Zoë', 'სერვერი Глава 🎮'],
            array_column(db()->select('name')->from('charset_child')->orderBy('name')->fetchAll(), 'name'),
        );
    }
}
