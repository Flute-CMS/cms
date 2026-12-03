<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\DbConnectionProbe;
use Flute\Tests\Support\FluteTestCase;

final class DbConnectionProbeDsnTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_a_dsn_delimiter_in_host_or_database_is_refused_before_connecting(): void
    {
        $probe = new DbConnectionProbe();

        self::assertSame('admin-server.db.test.invalid', $probe->probe(
            'mysql',
            'db;unix_socket=/x',
            3306,
            'site',
            'u',
            'p',
        ));
        self::assertSame('admin-server.db.test.invalid', $probe->probe(
            'mysql',
            'db',
            3306,
            'site;charset=x',
            'u',
            'p',
        ));
    }
}
