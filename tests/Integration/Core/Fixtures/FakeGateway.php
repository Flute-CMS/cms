<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Omnipay\Common\AbstractGateway;

final class FakeGateway extends AbstractGateway
{
    public function getName(): string
    {
        return 'Fake';
    }

    public function completePurchase(array $input): FakeGatewayRequest
    {
        return new FakeGatewayRequest($input);
    }
}
