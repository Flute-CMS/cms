<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Events\PaymentFailedEvent;
use Flute\Tests\Support\FluteTestCase;
use Omnipay\Common\Message\ResponseInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The gateway-driver path must never write the gateway row: only the notification journal and the gateway's own transactions are persisted.
 */
final class GatewayContextReadOnlyTest extends FluteTestCase
{
    private const JOURNAL = 'EventJournal.php';

    /** @var array<string, string> the layer's own stores => their one table */
    private const STORES = [
        self::JOURNAL => 'payment_webhook_events',
        'GatewayTransactions.php' => 'payment_gateway_transactions',
    ];

    /** @return iterable<string, array{0: string}> */
    public static function sources(): iterable
    {
        $files = [
            ...( glob(self::projectPath('app/Core/Modules/Payments/Gateway/*.php')) ?: [] ),
            ...( glob(self::projectPath('app/Core/Modules/Payments/Gateway/*/*.php')) ?: [] ),
        ];

        foreach ($files as $file) {
            if (!isset(self::STORES[basename($file)])) {
                yield basename($file) => [$file];
            }
        }
    }

    #[DataProvider('sources')]
    public function test_gateway_layer_performs_no_persistence(string $file): void
    {
        $source = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression('/->save(OrFail)?\(|setSettings\(|transaction\(/', $source);
        self::assertDoesNotMatchRegularExpression('/->(update|insert|delete)\(/', $source);
        self::assertStringNotContainsString('WalletLedger::apply', $source);
        self::assertStringNotContainsString('isPaid =', $source);
    }

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function stores(): iterable
    {
        foreach (self::STORES as $file => $table) {
            yield $file => [$file, $table];
        }
    }

    #[DataProvider('stores')]
    public function test_a_store_writes_only_its_own_table(string $file, string $table): void
    {
        $source = (string) file_get_contents(self::projectPath('app/Core/Modules/Payments/Gateway/' . $file));

        preg_match_all('/->(?:update|insert|delete)\(([^,)]*)/', $source, $writes);

        self::assertNotSame([], $writes[1]);
        self::assertSame(['self::TABLE'], array_values(array_unique(array_map('trim', $writes[1]))));
        self::assertStringContainsString("TABLE = '{$table}'", $source);
        self::assertDoesNotMatchRegularExpression('/->save(OrFail)?\(|setSettings\(|transaction\(/', $source);
        self::assertStringNotContainsString('payment_invoices', $source);
        self::assertStringNotContainsString('payment_gateways', $source);
    }

    public function test_failed_event_keeps_the_legacy_shape_and_carries_the_invoice(): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $invoice = new PaymentInvoice();

        self::assertSame($response, ( new PaymentFailedEvent($response) )->getResponse());
        self::assertNull(( new PaymentFailedEvent($response) )->getInvoice());

        $event = new PaymentFailedEvent(null, $invoice, 'declined');

        self::assertNull($event->getResponse());
        self::assertSame($invoice, $event->getInvoice());
        self::assertSame('declined', $event->getReason());
    }
}
