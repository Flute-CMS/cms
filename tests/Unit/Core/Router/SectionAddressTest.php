<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\AttributeRouteLoader;
use Flute\Core\Router\Router;
use Flute\Core\Router\SectionAddress;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Router\Fixtures\SectionAddressUnitController;

final class SectionAddressTest extends FluteTestCase
{
    public function test_an_address_is_one_lowercase_segment(): void
    {
        self::assertSame('shop', SectionAddress::clean('shop'));
        self::assertSame('my-shop-2', SectionAddress::clean(' /My-Shop-2/ '));
        self::assertSame(str_repeat('a', 32), SectionAddress::clean(str_repeat('a', 32)));

        foreach ([
            '',
            '/',
            'a/b',
            'a b',
            '-a',
            'a_b',
            'магазин',
            '{id}',
            '..',
            str_repeat('a', 33),
            null,
            5,
            ['a'],
        ] as $bad) {
            self::assertNull(SectionAddress::clean($bad), var_export($bad, true));
        }
    }

    public function test_the_placeholder_is_told_apart_from_a_route_parameter(): void
    {
        self::assertSame(1, preg_match(SectionAddress::PLACEHOLDER, '/{@shop.slug:shop}/cart/{id}', $match));
        self::assertSame(['{@shop.slug:shop}', 'shop.slug', 'shop'], $match);
        self::assertSame(0, preg_match(SectionAddress::PLACEHOLDER, '/{slug}/{@nokey:x}/{@a.b}'));
    }

    /** The cached definition must not carry the address of the day it was read. */
    public function test_the_definition_keeps_the_placeholder_as_written(): void
    {
        $loader = new AttributeRouteLoader($this->createStub(Router::class));
        $definitions = ( new \ReflectionMethod($loader, 'extractRouteDefinitions') )->invoke(
            $loader,
            SectionAddressUnitController::class,
        );

        self::assertSame('/{@zzunit.slug:zz-unit}/cart/{id}', $definitions[0]['uri']);
        self::assertSame('zzunit.cart', $definitions[0]['name']);
    }
}
