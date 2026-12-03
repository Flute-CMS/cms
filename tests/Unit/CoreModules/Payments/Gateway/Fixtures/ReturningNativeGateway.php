<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures;

use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Surfaces\Attributes\PaymentGatewayDriver;

/** The same gateway, also verifying the payer's return to the success page. */
#[PaymentGatewayDriver]
final class ReturningNativeGateway extends FakeNativeGateway
{
    public function definition(): GatewayDefinition
    {
        return parent::definition()->handlesReturn();
    }
}
