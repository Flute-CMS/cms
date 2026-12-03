<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\ProfileColorService;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ProfileColorServiceTest extends FluteTestCase
{
    /** @return iterable<string, array{string}> */
    public static function colors(): iterable
    {
        yield 'lime' => ['#BAFF68'];
        yield 'yellow' => ['#ffcc00'];
        yield 'blue' => ['#3b82f6'];
        yield 'near black' => ['#101010'];
    }

    #[DataProvider('colors')]
    public function test_name_variants_stay_readable_on_their_theme(string $hex): void
    {
        $variants = ProfileColorService::variants($hex);

        self::assertNotNull($variants);
        self::assertGreaterThanOrEqual(3.0, ProfileColorService::contrast($variants['light'], '#ffffff'));
        self::assertGreaterThanOrEqual(3.0, ProfileColorService::contrast($variants['dark'], '#1a1b1e'));
    }
}
