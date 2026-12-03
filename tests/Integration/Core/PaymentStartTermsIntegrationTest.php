<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Tests\Integration\Core\Fixtures\MethodsNativeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentStartTermsIntegrationTest extends IntegrationTestCase
{
    private const SECRET = 'phpunit-secret';

    private ?GatewaySandbox $sandbox = null;

    /** @var list<string> */
    private array $emails = [];

    private ?int $currencyId = null;

    protected function tearDown(): void
    {
        $this->sandbox?->cleanup();
        foreach ($this->emails as $email) {
            foreach (db()->select('id')->from('users')->where('email', $email)->fetchAll() as $row) {
                $id = (int) $row['id'];
                foreach (db()
                    ->select('transaction_id')
                    ->from('payment_invoices')
                    ->where('user_id', $id)
                    ->fetchAll() as $invoice) {
                    db()->delete('audit_logs', ['entity_id' => $invoice['transaction_id']])->run();
                }
                db()->delete('payment_invoices', ['user_id' => $id])->run();
                db()->delete('balance_histories', ['user_id' => $id])->run();
                db()->delete('users', ['id' => $id])->run();
            }
        }
        if ($this->currencyId !== null) {
            db()->delete('currency_payment_gateways', ['currency_id' => $this->currencyId])->run();
            db()->delete('currencies', ['id' => $this->currencyId])->run();
            cache()->delete('flute.currencies');
        }
        parent::tearDown();
    }

    public function test_expired_invoice_is_not_started_at_the_rate_of_its_day(): void
    {
        $this->sandbox = GatewaySandbox::for($this->bootApp('/payment/x', 'GET'), FakeNativeGateway::class, [
            'secret' => self::SECRET,
        ]);
        $gateway = $this->sandbox->gateway;

        db()->delete('currencies', ['code' => 'XTS'])->run();
        $currency = new Currency();
        $currency->code = 'XTS';
        $currency->minimum_value = 1.0;
        $currency->exchange_rate = 2.0;
        $currency->addPayment($gateway);
        $currency->save();
        $this->currencyId = $currency->id;

        $user = $this->user();
        $invoice = payments()
            ->processor()
            ->createInvoice($gateway->adapter, 100.0, null, 'XTS', $user, 'account:id:' . $user->id);
        $currency->exchange_rate = 1.0;
        $currency->save();
        db()->update(
            'payment_invoices',
            ['expires_at' => new \DateTimeImmutable('-3 days')],
            ['id' => $invoice->id],
        )->run();
        self::assertSame(1, app(InvoiceStates::class)->expire());
        app(DatabaseConnection::class)->getOrm()->getHeap()->clean();
        $invoice = PaymentInvoice::findByPK($invoice->id);

        foreach ([
            fn() => $this->sandbox->start($invoice),
            static fn() => payments()->processor()->processPayment($invoice, $gateway),
        ] as $start) {
            try {
                $start();
                self::fail('an expired invoice must not be sent to the gateway');
            } catch (PaymentException $e) {
                self::assertSame(__('lk.pay.invoice_expired'), $e->getMessage());
            }
        }

        self::assertFalse($this->sandbox->isPaid($invoice));
    }

    public function test_method_bonus_needs_the_method_confirmed_by_the_gateway(): void
    {
        $this->sandbox = GatewaySandbox::for($this->bootApp('/payment/x', 'GET'), MethodsNativeGateway::class, [
            'secret' => self::SECRET,
        ]);
        $gateway = $this->sandbox->gateway;
        $gateway->fee = 5.0;
        $gateway->methods = ['card', ['id' => 'wallet', 'fee' => 0, 'bonus' => 10]];
        $gateway->save();

        $user = $this->user();
        $unconfirmed = payments()
            ->processor()
            ->createInvoice($gateway->adapter, 100.0, null, null, $user, 'account:id:' . $user->id, 'wallet');
        $tx = (string) $unconfirmed->transactionId;
        $this->sandbox->start($unconfirmed);
        $this->sandbox->deliver($this->sandbox->notification([
            'tx' => $tx,
            'amount' => '100.00',
            'sign' => md5($tx . ':100.00:' . self::SECRET),
        ]));

        self::assertTrue($this->sandbox->isPaid($unconfirmed));
        self::assertSame(100.0, $this->sandbox->balance($unconfirmed), 'the wallet bonus without the wallet');

        $confirmed = payments()
            ->processor()
            ->createInvoice($gateway->adapter, 100.0, null, null, $user, 'account:id:' . $user->id, 'wallet');
        $this->sandbox->apply(GatewayEvent::paid((string) $confirmed->transactionId, '100.00', 'evt-wallet')->paidVia(
            'wallet',
        ));

        self::assertSame(210.0, $this->sandbox->balance($confirmed));
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Terms';
        $user->email = $this->emails[] = 'phpunit_terms_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        return $user;
    }
}
