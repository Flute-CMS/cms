<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Processors\InvoiceCreator;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** A gateway that wants the last digits of our invoice number unique gets them so. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InvoiceNumberTailIntegrationTest extends IntegrationTestCase
{
    private const TX = '900000123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp('/', 'GET')->get(DatabaseConnection::class)->getOrm();
        db()->delete('payment_invoices', ['transaction_id' => self::TX])->run();
    }

    protected function tearDown(): void
    {
        db()->delete('payment_invoices', ['transaction_id' => self::TX])->run();
        parent::tearDown();
    }

    public function test_a_taken_tail_is_drawn_again_and_only_for_a_gateway_that_asks(): void
    {
        $creator = new class(new EventDispatcher()) extends InvoiceCreator {
            /** @var list<array{string, string}> */
            public array $asked = [];

            public int $taken = 3;

            public function number(int $tail): string
            {
                return $this->generateTransactionId($tail, 'TailGateway');
            }

            public function realTailTaken(string $gateway, string $tail): bool
            {
                return parent::tailTaken($gateway, $tail);
            }

            protected function tailTaken(string $gatewayId, string $tail): bool
            {
                $this->asked[] = [$gatewayId, $tail];

                return $this->taken-- > 0;
            }
        };

        $plain = $creator->number(0);
        self::assertMatchesRegularExpression('/^\d{12}$/', $plain);
        self::assertSame([], $creator->asked, 'no tail rule, no extra question');

        $number = $creator->number(6);
        self::assertCount(4, $creator->asked, 'three taken tails were drawn again');
        self::assertSame(['TailGateway', substr($number, -6)], $creator->asked[3]);

        $creator->taken = 100;
        try {
            $creator->number(6);
            self::fail('an exhausted tail space must refuse the invoice');
        } catch (PaymentException) {
            $this->addToAssertionCount(1);
        }

        db()
            ->insert('payment_invoices')
            ->values([
                'transaction_id' => self::TX,
                'gateway' => 'TailGateway',
                'amount' => 1,
                'original_amount' => 1,
                'is_paid' => 0,
                'created_at' => date('Y-m-d H:i:s'),
                'user_id' => (int) db()->select('id')->from('users')->limit(1)->fetchAll()[0]['id'],
            ])
            ->run();

        self::assertTrue($creator->realTailTaken('TailGateway', '123456'));
        self::assertFalse($creator->realTailTaken('OtherGateway', '123456'));
        self::assertFalse($creator->realTailTaken('TailGateway', '654321'));
    }
}
