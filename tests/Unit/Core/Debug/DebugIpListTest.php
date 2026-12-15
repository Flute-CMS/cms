<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 4) . '/bootstrap/fatal-error-handler.php';

final class DebugIpListTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-debug-ips-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/config', 0o777, true);
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/config/app.php');
        @rmdir($this->dir . '/config');
        @rmdir($this->dir);
    }

    /** @return iterable<string, array{bool, list<string>|string, bool}> */
    public static function cases(): iterable
    {
        yield 'switched off, own address listed' => [false, ['10.0.0.5'], false];
        yield 'switched on, empty list' => [true, [], true];
        yield 'switched on, own address listed' => [true, ['10.0.0.5'], true];
        yield 'switched on, another address listed' => [true, ['10.0.0.9'], false];
        yield 'switched on, list is not a list' => [true, '10.0.0.9', false];
    }

    /** @param list<string>|string $ips */
    #[DataProvider('cases')]
    public function test_the_address_list_only_narrows_the_switch(bool $debug, array|string $ips, bool $expected): void
    {
        file_put_contents(
            $this->dir . '/config/app.php',
            '<?php return ' . var_export(['debug' => $debug, 'debug_ips' => $ips], true) . ';',
        );

        self::assertSame($expected, flute_early_detect_debug($this->dir));
    }
}
