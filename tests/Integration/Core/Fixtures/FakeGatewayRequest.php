<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

final class FakeGatewayRequest
{
    public function __construct(
        private array $input,
    ) {
    }

    public function send(): FakeGatewayResponse
    {
        return new FakeGatewayResponse($this->input);
    }
}
