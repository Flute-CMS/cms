<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Store;

use Flute\Core\Store\StoreTypeGenerator;
use Flute\Tests\Support\FluteTestCase;

final class StoreTypeGeneratorTest extends FluteTestCase
{
    public function test_generates_typescript_from_php_schemas(): void
    {
        $base = sys_get_temp_dir() . '/flute-store-types-' . bin2hex(random_bytes(4)) . '/';
        $dir = $base . 'app/Modules/Example/Store/Schemas';
        mkdir($dir, 0o777, true);
        file_put_contents($dir . '/PhpunitCounterSchema.php', <<<'PHP'
            <?php

            namespace Flute\Modules\Example\Store\Schemas;

            final class PhpunitCounterSchema implements \Flute\Core\Store\Schemas\StoreSchema
            {
                public int $count = 0;

                public int $step = 1;

                public ?string $label = null;

                public static function storeName(): string
                {
                    return 'counter';
                }
            }
            PHP);
        require_once $dir . '/PhpunitCounterSchema.php';

        $result = ( new StoreTypeGenerator($base) )->generate();

        self::assertSame(1, $result['count']);
        self::assertSame($base . 'types/flute-stores.d.ts', $result['path']);

        $dts = (string) file_get_contents($result['path']);

        self::assertStringContainsString('declare namespace FluteStores', $dts);
        self::assertStringContainsString('interface Counter', $dts);
        self::assertStringContainsString('count: number;', $dts);
        self::assertStringContainsString('step: number;', $dts);
        // ?string maps to a nullable union.
        self::assertStringContainsString('label: string | null;', $dts);
        self::assertStringContainsString('"counter": Counter;', $dts);
    }

    public function test_a_store_name_starting_with_a_digit_is_a_valid_identifier(): void
    {
        $name = new \ReflectionMethod(StoreTypeGenerator::class, 'interfaceName');

        self::assertSame('Store2fa', $name->invoke(new StoreTypeGenerator('/tmp/'), '2fa'));
        self::assertSame('ServerList', $name->invoke(new StoreTypeGenerator('/tmp/'), 'server-list'));
    }
}
