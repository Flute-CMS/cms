<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\FluteTestCase;

/** A test run keeps its compiled schema apart from the one the site serves. */
final class SchemaDirectoryTest extends FluteTestCase
{
    private string|false $saved = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->saved = getenv('ORM_SCHEMA_DIRECTORY');
    }

    protected function tearDown(): void
    {
        putenv($this->saved === false ? 'ORM_SCHEMA_DIRECTORY' : 'ORM_SCHEMA_DIRECTORY=' . $this->saved);
        parent::tearDown();
    }

    public function test_the_site_schema_lives_in_storage_app_and_a_set_directory_takes_it_over(): void
    {
        putenv('ORM_SCHEMA_DIRECTORY');
        self::assertSame(BASE_PATH . 'storage/app/orm_schema.php', DatabaseConnection::schemaFile());

        $dir = sys_get_temp_dir() . '/flute-orm-' . bin2hex(random_bytes(4));
        putenv('ORM_SCHEMA_DIRECTORY=' . $dir);
        self::assertSame($dir . '/orm_schema.php', DatabaseConnection::schemaFile());
        self::assertDirectoryExists($dir, 'created on first use');
        rmdir($dir);

        putenv('ORM_SCHEMA_DIRECTORY=storage/app/orm-test-w9');
        self::assertSame(BASE_PATH . 'storage/app/orm-test-w9/orm_schema.php', DatabaseConnection::schemaFile());
        @rmdir(BASE_PATH . 'storage/app/orm-test-w9');
    }
}
