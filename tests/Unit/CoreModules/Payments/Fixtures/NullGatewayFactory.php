<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Fixtures;

use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Omnipay\Common\GatewayInterface;

final class NullGatewayFactory extends GatewayFactory
{
    public function create(PaymentGateway $gatewayEntity): ?GatewayInterface
    {
        return null;
    }
}
