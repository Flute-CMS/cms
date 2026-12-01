<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Services\SiteEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SiteEnvironmentTest extends TestCase
{
    #[DataProvider('places')]
    public function testPlaceNeverLeavesTheEngineFolder(?string $file, ?int $line, string $want): void
    {
        self::assertSame($want, SiteEnvironment::place($file, $line));
    }

    /** @return iterable<array{?string, ?int, string}> */
    public static function places(): iterable
    {
        yield [BASE_PATH . 'app/Core/App.php', 12, 'app/Core/App.php:12'];
        yield ['/home/ivan.petrov/www/shared/Secret.php', 7, 'Secret.php:7'];
        yield ['C:\\Users\\ivan\\site\\x.php', null, 'x.php'];
        yield [null, 3, ''];
    }
}
