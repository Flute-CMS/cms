<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType as T;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Reversals\PaymentReversal;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\ReversalLedger;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Money on awkward numbers: exact to the cent, converted once, refunds never exceed the credit, balance equals the journal. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MoneyPrecisionIntegrationTest extends IntegrationTestCase
{
    private const ADAPTER = 'PHPUnitMoney';

    private const CURRENCY = 'ZZM';

    /** @var list<int> */
    private array $users = [];

    public function test_a_converted_amount_is_rounded_once_and_credited_as_stored(): void
    {
        $this->boot();

        try {
            $user = $this->user(0.0);
            $this->gateway(fee: 2.9, bonus: 5.0);
            $this->currency(91.2345);

            // 19.99 x 91.2345 = 1823.777655
            $invoice = payments()->processor()->createInvoice(self::ADAPTER, 19.99, null, self::CURRENCY, $user);
            $tx = (string) $invoice->transactionId;

            self::assertSame(
                [
                    'amount' => '1823.78',
                    'original_amount' => '19.99',
                    'exchange_rate' => '91.23450000',
                    'credited_amount' => null,
                ],
                $this->invoiceRow($tx),
            );
            self::assertSame(1823.78, $invoice->amount);
            self::assertSame(91.2345, $invoice->exchangeRate);

            // The rate moves between the invoice and the payment: the invoice does not.
            db()->update('currencies', ['exchange_rate' => '50'], ['code' => self::CURRENCY])->run();

            // What the gateway was told to charge: 19.99 + 2.9 % = 20.57.
            payments()->processor()->setInvoiceAsPaid($tx, 20.57, self::ADAPTER, self::CURRENCY);

            // 1823.78 + 5 % (91.189 -> 91.19)
            self::assertSame('1914.97', $this->balance($user));
            self::assertSame('1914.97', $this->invoiceRow($tx)['credited_amount']);
            self::assertSame('91.23450000', $this->invoiceRow($tx)['exchange_rate']);
            self::assertSame([['amount' => '1914.97', 'balance_after' => '1914.97']], $this->journal($user));
        } finally {
            $this->cleanup();
        }
    }

    public function test_an_amount_that_converts_to_nothing_or_beyond_the_column_is_refused(): void
    {
        $this->boot();

        try {
            $user = $this->user(0.0);
            $this->gateway();
            $currency = $this->currency(0.004);

            foreach ([0.01, 'not a number'] as $amount) {
                try {
                    payments()->processor()->createInvoice(self::ADAPTER, $amount, null, self::CURRENCY, $user);
                    self::fail('accepted ' . var_export($amount, true));
                } catch (PaymentException) {
                    self::addToAssertionCount(1);
                }
            }

            $currency->exchange_rate = 100;
            $currency->save();

            // 1 000 000.00 x 100 = 100 000 000.00: one cent more than an amount column holds.
            try {
                payments()->processor()->createInvoice(self::ADAPTER, 1_000_000, null, self::CURRENCY, $user);
                self::fail('accepted an amount beyond the column');
            } catch (PaymentException $e) {
                self::assertStringContainsString('maximum', $e->getMessage());
            }

            self::assertFalse(
                db()->select('id')->from('payment_invoices')->where('user_id', $user->id)->run()->fetch(),
            );
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_payment_one_cent_inside_the_tolerance_is_credited_and_one_outside_is_not(): void
    {
        $this->boot();
        app(ConfigurationService::class)->set('lk.amount_tolerance_percent', 1);

        try {
            $user = $this->user(0.0);
            $this->gateway(fee: 2.9);
            $this->currency(1);

            // Expected 20.57; 1 % of it is 0.2057, so the window ends at 20.37.
            $low = (string) payments()
                ->processor()
                ->createInvoice(self::ADAPTER, 19.99, null, self::CURRENCY, $user)
                ->transactionId;

            try {
                payments()->processor()->setInvoiceAsPaid($low, 20.36, self::ADAPTER, self::CURRENCY);
                self::fail('a payment below the window was credited');
            } catch (PaymentException) {
                self::assertSame('0.00', $this->balance($user));
                self::assertNull($this->invoiceRow($low)['credited_amount']);
            }

            payments()->processor()->setInvoiceAsPaid($low, 20.37, self::ADAPTER, self::CURRENCY);
            self::assertSame('19.99', $this->balance($user));
        } finally {
            $this->cleanup();
        }
    }

    public function test_float_noise_in_the_expected_amount_does_not_refuse_a_payment_at_the_cent(): void
    {
        $this->boot();
        app(ConfigurationService::class)->set('lk.amount_tolerance_percent', 1);

        try {
            $user = $this->user(0.0);
            $this->gateway();

            // 0.1 + 0.2 is 0.30000000000000004; the allowance is one cent, so 0.29 is inside it.
            $tx = (string) payments()
                ->processor()
                ->createInvoice(self::ADAPTER, 0.1 + 0.2, null, null, $user)
                ->transactionId;
            self::assertSame('0.30', $this->invoiceRow($tx)['amount']);

            try {
                payments()->processor()->setInvoiceAsPaid($tx, 0.28, self::ADAPTER);
                self::fail('a payment two cents short was credited');
            } catch (PaymentException) {
                self::assertSame('0.00', $this->balance($user));
            }

            payments()->processor()->setInvoiceAsPaid($tx, 0.29, self::ADAPTER);
            self::assertSame('0.30', $this->balance($user));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_three_decimal_currency_is_charged_and_compared_in_its_own_minor_unit(): void
    {
        $this->boot();
        app(ConfigurationService::class)->set('lk.amount_tolerance_percent', 1);

        try {
            $user = $this->user(0.0);
            $this->gateway(fee: 2.9);
            $this->currency(250, 'KWD');

            // 10.50 KWD + 2.9 % = 10.8045 -> 10.805 KWD; the window ends at 10.697.
            $tx = (string) payments()
                ->processor()
                ->createInvoice(self::ADAPTER, 10.5, null, 'KWD', $user)
                ->transactionId;

            try {
                payments()->processor()->setInvoiceAsPaid($tx, 10.696, self::ADAPTER, 'KWD');
                self::fail('a payment below the window was credited');
            } catch (PaymentException) {
                self::assertSame('0.00', $this->balance($user));
            }

            payments()->processor()->setInvoiceAsPaid($tx, 10.697, self::ADAPTER, 'KWD');
            self::assertSame('2625.00', $this->balance($user));

            // The ceiling is what the gateway confirmed, 10.697, third decimal included.
            $kwd = static fn(string $event, int $minor): bool => payments()
                ->processor()
                ->applyReversal(new PaymentReversal(T::Refund, $tx, $event, $minor, 'KWD', places: 3));
            $this->assertRefundRejected($tx, 'kwd-over', 1070);
            self::assertTrue($this->refund($tx, 'kwd-1', 500), 'a ×100 amount still reads as 5.000');
            try {
                $kwd('kwd-over-3', 5698);
                self::fail('one fils over the rest was refunded');
            } catch (PaymentException) {
                self::addToAssertionCount(1);
            }
            self::assertTrue($kwd('kwd-rest', 5697));
            self::assertSame('0.00', $this->balance($user));
            $invoice = PaymentInvoice::findOne(['transactionId' => $tx]);
            self::assertSame('refunded', ReversalLedger::refundStatus(
                $invoice->id,
                ReversalLedger::paidMinor($invoice),
                3,
            ));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_zero_decimal_currency_is_refunded_up_to_what_the_gateway_took_whatever_the_fee_is_now(): void
    {
        $this->boot();

        try {
            $user = $this->user(0.0);
            $gateway = $this->gateway(fee: 2.9);
            $this->currency(1, 'JPY');

            // 100 JPY + 2.9 % = 102.9 -> 103 JPY at the gateway.
            $tx = (string) payments()
                ->processor()
                ->createInvoice(self::ADAPTER, 100, null, 'JPY', $user)
                ->transactionId;
            payments()->processor()->setInvoiceAsPaid($tx, 103, self::ADAPTER, 'JPY');
            self::assertSame('100.00', $this->balance($user));

            $gateway->fee = 50.0;
            $gateway->save();
            $invoice = PaymentInvoice::findOne(['transactionId' => $tx]);
            self::assertSame(103, ReversalLedger::paidMinor($invoice), 'whole yen');

            self::assertTrue($this->refund($tx, 'jpy-1', 5000));
            $this->assertRefundRejected($tx, 'jpy-over', 5400);
            self::assertTrue($this->refund($tx, 'jpy-2', 5300));
            self::assertSame('0.00', $this->balance($user));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_refund_by_hand_is_no_finer_than_the_currency_and_may_still_close_the_invoice(): void
    {
        $this->boot();

        try {
            $user = $this->user(0.0);
            $this->gateway();
            $this->currency(1, 'JPY');
            $tx = (string) payments()
                ->processor()
                ->createInvoice(self::ADAPTER, 103, null, 'JPY', $user)
                ->transactionId;
            payments()->processor()->setInvoiceAsPaid($tx, 103, self::ADAPTER, 'JPY');
            $byHand = static fn(string $event, int $minor): bool => payments()
                ->processor()
                ->applyReversal(new PaymentReversal(T::Refund, $tx, $event, $minor, 'JPY'), $user);

            try {
                $byHand('hand-half', 50);
                self::fail('0.50 JPY must be refused');
            } catch (PaymentException) {
                self::addToAssertionCount(1);
            }
            self::assertTrue($byHand('hand-one', 100));
            self::assertTrue($this->refund($tx, 'psp-rest', 10200), 'the gateway still returns the rest in full');
        } finally {
            $this->cleanup();
        }
    }

    public function test_an_invoice_in_a_currency_code_that_is_not_iso_is_read_in_two_decimals(): void
    {
        $this->boot();

        try {
            $user = $this->user(0.0);
            $this->gateway();
            $currency = $this->currency(1);
            $tx = (string) payments()
                ->processor()
                ->createInvoice(self::ADAPTER, 10, null, self::CURRENCY, $user)
                ->transactionId;
            payments()->processor()->setInvoiceAsPaid($tx, 10, self::ADAPTER, self::CURRENCY);
            db()->update('currencies', ['code' => 'COINS'], ['id' => $currency->id])->run();
            $currency->code = 'COINS';
            $invoice = PaymentInvoice::findOne(['transactionId' => $tx]);
            self::assertInstanceOf(PaymentInvoice::class, $invoice);
            self::assertSame('COINS', $invoice->currency?->code);

            self::assertSame(1000, ReversalLedger::paidMinor($invoice));
            self::assertTrue($this->refund($tx, 'coins-1', 400), 'a refund event is applied, not a 500');
        } finally {
            $this->cleanup();
        }
    }

    public function test_partial_refunds_on_awkward_numbers_never_take_more_than_was_credited(): void
    {
        $this->boot();

        try {
            // paid 0.30 (0.1 + 0.2), credited 0.33
            [$small, $smallTx] = $this->paidInvoice(0.1 + 0.2, 0.1 + 0.2 + 0.03);
            foreach (['a', 'b', 'c'] as $event) {
                self::assertTrue($this->refund($smallTx, 's-' . $event, Minor::of(0.1)));
            }
            self::assertSame('0.00', $this->balance($small));
            self::assertSame(['-0.11', '-0.11', '-0.11'], $this->deltas($smallTx));
            $this->assertRefundRejected($smallTx, 's-d', 1);

            // paid 100.00, credited 110.03, refunded in thirds
            [$user, $tx] = $this->paidInvoice(100.0, 110.03);
            self::assertTrue($this->refund($tx, 't-1', 3333));
            self::assertTrue($this->refund($tx, 't-2', 3333));
            $this->assertRefundRejected($tx, 't-over', 3335);
            self::assertTrue($this->refund($tx, 't-3', 3334));

            self::assertSame(['-36.67', '-36.67', '-36.69'], $this->deltas($tx));
            self::assertSame('0.00', $this->balance($user));
            $this->assertRefundRejected($tx, 't-4', 1);
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_balance_is_the_sum_of_its_journal_after_awkward_operations(): void
    {
        $this->boot();

        try {
            $user = $this->user(0.0);

            foreach ([0.1, 0.2, 19.99 * 3, 1.005, 2.675, 33.335, 0.1 + 0.2] as $sum) {
                user()->topup($sum, $user, 'phpunit');
            }
            user()->unbalance(0.1 + 0.2, $user, 'phpunit');
            user()->unbalance(0.57, $user, 'phpunit');
            user()->unbalance(19.99 * 3, $user, 'phpunit');
            user()->refund(0.07, $user, 'phpunit');

            // 0.10 + 0.20 + 59.97 + 1.01 + 2.68 + 33.34 + 0.30 - 0.30 - 0.57 - 59.97 + 0.07
            self::assertSame('36.83', $this->balance($user));

            $row = db()
                ->query('SELECT SUM(h.amount) AS total, COUNT(*) AS n FROM '
                . db()->getPrefix()
                . 'balance_histories h WHERE h.user_id = ?', [$user->id])
                ->fetch();
            self::assertSame(['total' => '36.83', 'n' => 11], [
                'total' => (string) $row['total'],
                'n' => (int) $row['n'],
            ]);

            $journal = $this->journal($user);
            self::assertSame('36.83', end($journal)['balance_after']);

            $running = 0;
            foreach ($journal as $entry) {
                $running += Minor::of($entry['amount']);
                self::assertSame($running, Minor::of($entry['balance_after']));
            }
        } finally {
            $this->cleanup();
        }
    }

    private function boot(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->cleanup();
    }

    private function user(float $balance): User
    {
        $user = new User();
        $user->name = 'PHPUnit Money';
        $user->email = 'phpunit_money_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $balance;
        $user->save();
        $this->users[] = $user->id;

        return $user;
    }

    private function gateway(float $fee = 0.0, float $bonus = 0.0): PaymentGatewayEntity
    {
        $gateway = new PaymentGatewayEntity();
        $gateway->name = 'PHPUnit Money Gateway';
        $gateway->adapter = self::ADAPTER;
        $gateway->enabled = true;
        $gateway->fee = $fee;
        $gateway->bonus = $bonus;
        $gateway->save();

        return $gateway;
    }

    private function currency(float $rate, string $code = self::CURRENCY): Currency
    {
        $currency = new Currency();
        $currency->code = $code;
        $currency->exchange_rate = $rate;
        $currency->minimum_value = 0.01;
        $currency->addPayment(PaymentGatewayEntity::findOne(['adapter' => self::ADAPTER]));
        $currency->save();

        return $currency;
    }

    /** @return array{0: User, 1: string} a paid invoice without a currency and the credit it left */
    private function paidInvoice(float $paid, float $credited): array
    {
        $user = $this->user(0.0);
        $tx = 'phpunit-money-' . bin2hex(random_bytes(4));

        $invoice = new PaymentInvoice();
        $invoice->user = $user;
        $invoice->gateway = 'phpunit';
        $invoice->transactionId = $tx;
        $invoice->amount = Minor::major(Minor::of($paid));
        $invoice->originalAmount = Minor::major(Minor::of($paid));
        $invoice->creditedAmount = Minor::major(Minor::of($credited));
        $invoice->promoCode = null;
        $invoice->currency = null;
        $invoice->isPaid = true;
        $invoice->paidAt = new DateTimeImmutable();
        $invoice->save();

        user()->topup($credited, $user, 'payment');

        return [$user, $tx];
    }

    private function refund(string $tx, string $event, int $minor): bool
    {
        return payments()->processor()->applyReversal(new PaymentReversal(T::Refund, $tx, $event, $minor));
    }

    private function assertRefundRejected(string $tx, string $event, int $minor): void
    {
        try {
            $this->refund($tx, $event, $minor);
            self::fail('Refund must be rejected: ' . $event);
        } catch (PaymentException) {
            self::addToAssertionCount(1);
        }
    }

    /** @return list<string> balance deltas of the invoice's refunds, in order */
    private function deltas(string $tx): array
    {
        $invoiceId = (int) db()
            ->select('id')
            ->from('payment_invoices')
            ->where('transaction_id', $tx)
            ->run()
            ->fetchColumn();
        $rows = db()
            ->select('balance_delta')
            ->from('payment_reversals')
            ->where('invoice_id', $invoiceId)
            ->orderBy('id', 'ASC')
            ->fetchAll();

        return array_map(static fn(array $row): string => (string) $row['balance_delta'], $rows);
    }

    private function balance(User $user): string
    {
        return (string) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn();
    }

    /** @return list<array{amount: string, balance_after: string}> */
    private function journal(User $user): array
    {
        $rows = db()
            ->select('amount', 'balance_after')
            ->from('balance_histories')
            ->where('user_id', $user->id)
            ->orderBy('id', 'ASC')
            ->fetchAll();

        return array_map(static fn(array $row): array => [
            'amount' => (string) $row['amount'],
            'balance_after' => (string) $row['balance_after'],
        ], $rows);
    }

    /** @return array{amount: string, original_amount: string, exchange_rate: ?string, credited_amount: ?string} */
    private function invoiceRow(string $tx): array
    {
        $row = db()
            ->select('amount', 'original_amount', 'exchange_rate', 'credited_amount')
            ->from('payment_invoices')
            ->where('transaction_id', $tx)
            ->run()
            ->fetch();

        return array_map(static fn(mixed $value): ?string => $value === null ? null : (string) $value, $row);
    }

    private function cleanup(): void
    {
        $db = db();
        foreach ($this->users as $id) {
            foreach ($db->select('id')->from('payment_invoices')->where('user_id', $id)->fetchAll() as $row) {
                $db->delete('payment_reversals', ['invoice_id' => (int) $row['id']])->run();
            }
            $db->delete('balance_histories', ['user_id' => $id])->run();
            $db->delete('payment_invoices', ['user_id' => $id])->run();
            $db->delete('users', ['id' => $id])->run();
        }
        $this->users = [];

        // Only the currencies this test bound to its own gateway.
        foreach ($db->select('id')->from('payment_gateways')->where('adapter', self::ADAPTER)->fetchAll() as $gateway) {
            $bound = $db
                ->select('currency_id')
                ->from('currency_payment_gateways')
                ->where('paymentGateway_id', (int) $gateway['id'])
                ->fetchAll();
            $db->delete('currency_payment_gateways', ['paymentGateway_id' => (int) $gateway['id']])->run();
            foreach ($bound as $row) {
                $db->delete('currencies', ['id' => (int) $row['currency_id']])->run();
            }
        }
        $db->delete('payment_gateways', ['adapter' => self::ADAPTER])->run();
        orm()->getHeap()->clean();
    }
}
