<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\ManyDrivers\Gateways\Demo;

use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;

/** A driver kept in a folder of its own, below the module root. */
final class NestedGateway extends FakeNativeGateway
{
}
