<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\Payments\GatewayContractTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The contract test itself, run on the fixture gateway (POST only, md5 signature). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayContractSelfTest extends GatewayContractTestCase
{
    protected function driverClass(): string
    {
        return FakeNativeGateway::class;
    }

    protected function settings(): array
    {
        return ['secret' => 'phpunit-contract-secret'];
    }

    protected function paidNotification(string $transactionId, string $amount, string $method): FluteRequest
    {
        return $this->sandbox->notification([
            'tx' => $transactionId,
            'amount' => $amount,
            'sign' => FakeNativeGateway::sign($transactionId, $amount, $this->settings()['secret']),
        ], $method);
    }

    protected function forgedNotification(string $transactionId, string $amount): FluteRequest
    {
        return $this->sandbox->notification(['tx' => $transactionId, 'amount' => $amount, 'sign' => md5('forged')]);
    }
}
