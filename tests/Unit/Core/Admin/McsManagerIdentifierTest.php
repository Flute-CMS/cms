<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Services\McsManagerClient;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class McsManagerIdentifierTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_hex_pair_packs_into_the_64_char_identifier_column(): void
    {
        $daemon = 'A1B2C3D4E5F60718293A4B5C6D7E8F90';
        $uuid = '0f1e2d3c4b5a69788796a5b4c3d2e1f0';

        $identifier = McsManagerClient::identifier($daemon, $uuid);

        self::assertSame(64, strlen($identifier));
        self::assertSame(['daemonId' => strtolower($daemon), 'uuid' => $uuid], McsManagerClient::split($identifier));
    }

    public function test_non_hex_daemon_falls_back_to_a_separated_pair(): void
    {
        $identifier = McsManagerClient::identifier('node-1', 'abc');

        self::assertSame('node-1:abc', $identifier);
        self::assertSame(['daemonId' => 'node-1', 'uuid' => 'abc'], McsManagerClient::split($identifier));
    }

    public function test_split_rejects_an_identifier_that_is_not_a_pair(): void
    {
        $this->expectException(RuntimeException::class);

        McsManagerClient::split('d3f1c0ffee');
    }
}
