<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Wire\StudioPagesSurface;
use PHPUnit\Framework\TestCase;

final class StudioPagesRowsTest extends TestCase
{
    public function test_home_comes_first_then_names_in_natural_order_ignoring_case(): void
    {
        $rows = StudioPagesSurface::rows(
            [
                ['id' => 1, 'name' => 'Page 10', 'slug' => 'p10'],
                ['id' => 2, 'name' => 'Zeta', 'slug' => 'zeta'],
                ['id' => 3, 'name' => 'about', 'slug' => 'about'],
                ['id' => 4, 'name' => 'Page 2', 'slug' => 'p2'],
                ['id' => 5, 'name' => 'Главная', 'slug' => 'home'],
            ],
            0,
            static fn(string $slug): bool => $slug === 'zeta',
        );

        self::assertSame(['Главная', 'about', 'Page 2', 'Page 10', 'Zeta'], array_column($rows, 'name'));
        self::assertSame(
            [false, false, false, false, true],
            array_column($rows, 'shadowed'),
            'a page at an address a section answers is marked',
        );
    }
}
