<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\DatabaseProbe;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;

final class DatabaseProbeTest extends FluteTestCase
{
    public function test_an_unknown_driver_and_an_empty_port_fall_back_to_mysql_defaults(): void
    {
        $db = DatabaseProbe::fromRequest(FluteRequest::create('/install/database', 'POST', [
            'driver' => 'sqlite',
            'database' => ' flute ',
            'username' => 'flute',
        ]));

        self::assertSame('mysql', $db['driver']);
        self::assertSame('3306', $db['port']);
        self::assertSame('localhost', $db['host']);
        self::assertSame('flute', $db['database']);
    }

    public function test_a_container_stack_fills_the_form_without_the_password(): void
    {
        putenv('DB_HOST=db');
        putenv('DB_PORT=3306');
        putenv('DB_DATABASE=flute');
        putenv('DB_USERNAME=flute');
        putenv('DB_PASSWORD=secret');

        try {
            self::assertSame(
                ['driver' => 'mysql', 'host' => 'db', 'port' => '3306', 'database' => 'flute', 'username' => 'flute'],
                DatabaseProbe::fromEnvironment(),
            );
        } finally {
            putenv('DB_HOST');
            putenv('DB_PORT');
            putenv('DB_DATABASE');
            putenv('DB_USERNAME');
            putenv('DB_PASSWORD');
        }
    }

    public function test_no_container_stack_leaves_the_form_empty(): void
    {
        putenv('DB_HOST');

        self::assertNull(DatabaseProbe::fromEnvironment());
    }

    public function test_names_that_could_leave_the_statement_are_refused(): void
    {
        $probe = new DatabaseProbe();
        $base = [
            'driver' => 'mysql',
            'host' => 'localhost',
            'port' => '3306',
            'database' => 'flute',
            'username' => 'flute',
            'password' => '',
            'prefix' => 'flute_',
        ];

        self::assertSame([], $probe->validate($base));
        self::assertArrayHasKey('database', $probe->validate(['database' => 'flute`; DROP DATABASE x'] + $base));
        self::assertArrayHasKey('database', $probe->validate(['database' => ''] + $base));
        self::assertArrayHasKey('host', $probe->validate(['host' => 'localhost;dbname=mysql'] + $base));
        self::assertArrayHasKey('port', $probe->validate(['port' => '33o6'] + $base));
        self::assertArrayHasKey('username', $probe->validate(['username' => ''] + $base));
    }
}
