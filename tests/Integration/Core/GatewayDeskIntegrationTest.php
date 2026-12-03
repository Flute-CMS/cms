<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Tests\Integration\Core\Fixtures\AskingNativeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A gateway that asks the site: lookup, remembered transactions, money only through the desk. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayDeskIntegrationTest extends IntegrationTestCase
{
    private const TOKEN = 'phpunit-asking-token';

    private GatewaySandbox $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = GatewaySandbox::for(
            $this->bootApp('/api/payments/AskingNative/webhook', 'POST'),
            AskingNativeGateway::class,
            ['testMode' => false, 'token' => self::TOKEN],
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            db()->delete('payment_gateway_transactions', ['gateway' => 'AskingNative'])->run();
            $this->sandbox->cleanup();
        }

        parent::tearDown();
    }

    public function test_the_gateway_reads_the_invoice_reserves_and_confirms_once(): void
    {
        $invoice = $this->sandbox->invoice('100.00');
        $tx = (string) $invoice->transactionId;

        self::assertSame(['amount' => '100.00', 'paid' => false], $this->call(['method' => 'check', 'tx' => $tx]));
        self::assertSame(['created' => 1000], $this->call(['method' => 'reserve', 'tx' => $tx, 'id' => 'g-1']));
        self::assertFalse($this->sandbox->isPaid($invoice), 'a reservation moves no money');

        self::assertSame(['outcome' => 'accepted'], $this->call(['method' => 'confirm', 'id' => 'g-1']));
        self::assertSame(['outcome' => 'duplicate'], $this->call(['method' => 'confirm', 'id' => 'g-1']));
        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertSame(100.0, $this->sandbox->balance($invoice));
        self::assertSame(1, $this->sandbox->ledgerRows($invoice));

        self::assertSame(
            [['g-1', 'confirmed', ['time' => 1000, 'confirmed' => 2000]]],
            $this->call(['method' => 'recall', 'tx' => $tx]),
        );
        self::assertSame(['amount' => '100.00', 'paid' => true], $this->call(['method' => 'check', 'tx' => $tx]));
    }

    public function test_an_invoice_of_another_gateway_is_not_shown(): void
    {
        $foreign = $this->sandbox->invoice('100.00', 'SomeOtherGateway');

        self::assertSame(
            ['error' => 'not_found'],
            $this->call([
                'method' => 'check',
                'tx' => (string) $foreign->transactionId,
            ]),
        );
    }

    public function test_a_refused_caller_is_answered_by_the_driver_and_journaled(): void
    {
        $invoice = $this->sandbox->invoice('100.00');
        $response = $this->sandbox->deliver($this->sandbox->notification(body: (string) json_encode([
            'token' => 'wrong',
            'method' => 'check',
            'tx' => (string) $invoice->transactionId,
        ])));

        self::assertSame([200, '{"error":"auth"}'], [$response->getStatusCode(), $response->getContent()]);
        self::assertStringContainsString('rejected', $this->sandbox->journal());
        self::assertStringNotContainsString(self::TOKEN, $this->sandbox->journal());
        self::assertFalse($this->sandbox->isPaid($invoice));
    }

    /**
     * @param array<string, string> $call
     *
     * @return array<array-key, mixed>
     */
    private function call(array $call): array
    {
        $response = $this->sandbox->deliver($this->sandbox->notification(body: (string) json_encode([
            'token' => self::TOKEN,
        ] + $call)));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        return (array) json_decode((string) $response->getContent(), true);
    }
}
