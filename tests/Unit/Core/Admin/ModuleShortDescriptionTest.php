<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Marketplace\Services\ModuleCategoryService;
use PHPUnit\Framework\TestCase;

final class ModuleShortDescriptionTest extends TestCase
{
    public function test_hyphens_inside_words_stay_and_list_markers_go(): void
    {
        $text = ( new ModuleCategoryService([]) )->getShortDescription(
            "## Магазин\n\n- 3D-превью товара\n- Discord-бот для заказов\n\n---",
            'ru',
        );

        self::assertSame('Магазин 3D-превью товара Discord-бот для заказов', $text);
    }
}
