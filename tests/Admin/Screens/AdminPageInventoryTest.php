<?php

declare(strict_types = 1);

namespace Flute\Tests\Admin\Screens;

use Flute\Admin\UI\Page;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\PageInventory;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Guards the admin Page inventory: every route registers a concrete Page class.
 */
final class AdminPageInventoryTest extends FluteTestCase
{
    public function test_admin_page_inventory_is_not_empty(): void
    {
        self::assertNotEmpty(PageInventory::registeredPages());
    }

    #[DataProvider('registeredPageProvider')]
    public function test_registered_page_routes_point_to_page_classes(
        string $path,
        string $route,
        string $class,
    ): void {
        self::assertTrue(class_exists($class), "{$path} registers {$route} with missing class {$class}.");
        self::assertTrue(
            is_subclass_of($class, Page::class),
            "{$path} registers {$route} with non-Page class {$class}.",
        );
    }

    public function test_every_concrete_page_class_has_a_registered_route(): void
    {
        $registered = array_column(PageInventory::registeredPages(), 'class');
        $missing = array_values(array_diff(PageInventory::concretePageClasses(), $registered));

        self::assertSame([], $missing);
    }

    /**
     * @return iterable<string, array{path:string, route:string, class:string}>
     */
    public static function registeredPageProvider(): iterable
    {
        foreach (PageInventory::registeredPages() as $page) {
            yield $page['class'] . ' ' . $page['route'] => $page;
        }
    }
}
