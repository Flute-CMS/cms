<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Omnipay\Common\GatewayInterface;

final class FakeGatewayFactory extends GatewayFactory
{
    public function __construct(
        private FakeGateway $gateway,
    ) {
    }

    public function create(PaymentGatewayEntity $gatewayEntity): ?GatewayInterface
    {
        return $this->gateway;
    }
}
