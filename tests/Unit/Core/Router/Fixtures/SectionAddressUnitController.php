<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router\Fixtures;

use Flute\Core\Router\Annotations\Route as RouteAttribute;

#[RouteAttribute('/{@zzunit.slug:zz-unit}', name: 'zzunit.')]
final class SectionAddressUnitController
{
    #[RouteAttribute('cart/{id}', name: 'cart')]
    public function cart(): void
    {
    }
}
