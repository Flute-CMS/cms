<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Payment\Support\GatewaySaver;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Flute\Core\Modules\Payments\Services\CodeRedemption;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Tests\Integration\Core\Fixtures\CodeNativeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Payments\GatewaySandbox;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/** A prepaid code: the gateway names the sum, one invoice per code, credited once through the intake. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CodeRedemptionIntegrationTest extends IntegrationTestCase
{
    private GatewaySandbox $sandbox;

    private User $user;

    private CodeRedemption $codes;

    /** @var list<int> */
    private array $others = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = GatewaySandbox::for($this->bootApp('/lk/code/CodeNative', 'POST'), CodeNativeGateway::class, [
            'testMode' => false,
            'key' => 'phpunit-code-key',
        ]);

        // The code page is named by its absolute address; the shipped config leaves the site address empty.
        config()->set('app.url', 'https://flute.test');
        $eur = $this->sandbox->currencyOf('EUR');
        $eur->addPayment($this->sandbox->gateway);
        $eur->save();
        // Saved switched off while the code currency was not bound yet.
        $this->sandbox->gateway->enabled = true;
        $this->sandbox->gateway->save();

        $this->user = new User();
        $this->user->name = 'PHPUnit Codes';
        $this->user->email = 'phpunit_codes_' . bin2hex(random_bytes(6)) . '@example.test';
        $this->user->verified = true;
        $this->user->approved = true;
        $this->user->balance = 0.0;
        $this->user->save();
        user()->setCurrentUser($this->user);

        $this->codes = app(CodeRedemption::class);
        CodeNativeGateway::$taken = [];
        CodeNativeGateway::$asked = 0;
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            $db = db();
            $db->delete('currency_payment_gateways', ['paymentGateway_id' => $this->sandbox->gateway->id])->run();
            foreach ($db
                ->select('transaction_id')
                ->from('payment_invoices')
                ->where('gateway', 'CodeNative')
                ->fetchAll() as $row) {
                $db->delete('audit_logs', ['entity_id' => $row['transaction_id']])->run();
            }
            $db->delete('audit_logs', ['action' => 'payment.code.refused'])->run();
            $db->delete('payment_invoices', ['gateway' => 'CodeNative'])->run();
            $db->delete('payment_redeemed_codes', ['gateway' => 'CodeNative'])->run();
            foreach ($this->others as $id) {
                $db->delete('balance_histories', ['user_id' => $id])->run();
                $db->delete('users', ['id' => $id])->run();
            }
            $db->delete('balance_histories', ['user_id' => $this->user->id])->run();
            $db->delete('users', ['id' => $this->user->id])->run();
            $this->sandbox->cleanup();
        }

        parent::tearDown();
    }

    public function test_the_code_page_frames_only_a_web_shop(): void
    {
        $render = fn(string $shop): string => (string) view('flute::pages.lk.code', [
            'gateway' => $this->sandbox->gateway,
            'shop' => $shop,
        ])->render();

        self::assertStringContainsString('<iframe src="https://shop.example/buy"', $render('https://shop.example/buy'));
        self::assertStringNotContainsString('<iframe', $render('javascript:alert(1)'));
    }

    public function test_a_code_is_credited_once_by_the_sum_the_gateway_names(): void
    {
        $invoice = $this->codes->redeem($this->sandbox->gateway, ' GOOD 25 ');

        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertSame('EUR', $invoice->currency?->code);
        self::assertSame(25.0, $invoice->originalAmount);
        self::assertSame(round($invoice->amount, 2), $this->sandbox->balance($invoice));
        self::assertSame(1, $this->sandbox->ledgerRows($invoice));

        try {
            $this->codes->redeem($this->sandbox->gateway, 'GOOD25');
            self::fail('a credited code is refused');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.used'), $e->getMessage());
        }

        self::assertSame(1, CodeNativeGateway::$asked, 'the gateway is asked about a code once');
        self::assertSame(1, $this->sandbox->ledgerRows($invoice));
        self::assertCount(1, PaymentInvoice::query()->where(['gateway' => 'CodeNative'])->fetchAll());
        self::assertNotSame(
            [],
            db()
                ->select()
                ->from('audit_logs')
                ->where('action', 'payment.code.redeemed')
                ->where('entity_id', $invoice->transactionId)
                ->fetchAll(),
        );
    }

    public function test_a_refused_code_opens_nothing_and_is_audited(): void
    {
        try {
            $this->codes->redeem($this->sandbox->gateway, 'WRONG1');
            self::fail('the gateway refused the code');
        } catch (PaymentException $e) {
            self::assertSame('invalid code', $e->getMessage());
        }

        self::assertSame([], PaymentInvoice::query()->where(['gateway' => 'CodeNative'])->fetchAll());
        self::assertNotSame(
            [],
            db()->select()->from('audit_logs')->where('action', 'payment.code.refused')->fetchAll(),
        );
    }

    public function test_attempts_are_limited_per_account_and_the_format_is_checked_first(): void
    {
        try {
            $this->codes->redeem($this->sandbox->gateway, 'кириллица');
            self::fail('a mistyped code is refused');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.bad_format'), $e->getMessage());
        }

        $tooMany = false;
        for ($i = 0; $i < ( CodeRedemption::ATTEMPTS_PER_HOUR + 1 ); ++$i) {
            try {
                $this->codes->redeem($this->sandbox->gateway, 'WRONG' . $i);
            } catch (PaymentException $e) {
                $tooMany = $e->getMessage() === __('lk_code.too_many');
            }
        }

        self::assertTrue($tooMany);
        self::assertLessThan(CodeRedemption::ATTEMPTS_PER_HOUR, CodeNativeGateway::$asked);
    }

    public function test_a_code_taken_by_the_gateway_but_not_credited_is_finished_without_asking_again(): void
    {
        $invoice = payments()->processor()->createInvoice('CodeNative', '40', null, 'EUR');
        $key = 'code:' . hash('sha256', 'GOOD40');
        app(InvoiceStates::class)->pending($invoice->id, $key);
        CodeNativeGateway::$taken['GOOD40'] = true;

        $credited = $this->codes->redeem($this->sandbox->gateway, 'GOOD40');

        self::assertSame($invoice->transactionId, $credited->transactionId);
        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertSame(0, CodeNativeGateway::$asked);
    }

    public function test_a_gateway_fee_closes_codes_and_the_top_up_window_leads_to_the_code_page(): void
    {
        $this->sandbox->gateway->fee = 5;
        try {
            $this->codes->redeem($this->sandbox->gateway, 'GOOD10');
            self::fail('a fee would fail every amount check');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.closed'), $e->getMessage());
        }
        $this->sandbox->gateway->fee = 0;
        self::assertSame(0, CodeNativeGateway::$asked, 'a misconfigured gateway is not asked');

        // Straight from the driver: the test site lives on http, which core refuses outside test mode.
        $checkout = $this->sandbox->driver->start(
            new PaymentRequest('phpunit-code', Money::ofMajor('10', 'EUR'), 'Top-up', 'en', null, '203.0.113.7'),
            $this->sandbox->context(),
        );

        self::assertSame(Checkout::REDIRECT, $checkout->kind);
        self::assertStringEndsWith('/lk/code/CodeNative', (string) $checkout->url);
    }

    public function test_one_code_is_one_credit_whatever_the_case_spaces_or_account(): void
    {
        $this->codes->redeem($this->sandbox->gateway, 'GOOD15');

        foreach (['good15', ' G O O D 1 5 '] as $variant) {
            try {
                $this->codes->redeem($this->sandbox->gateway, $variant);
                self::fail('the same code in another case is the same code');
            } catch (PaymentException $e) {
                self::assertSame(__('lk_code.used'), $e->getMessage());
            }
        }

        user()->setCurrentUser($this->otherUser());
        try {
            $this->codes->redeem($this->sandbox->gateway, 'GOOD15');
            self::fail('another account cannot credit a used code');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.used'), $e->getMessage());
        }

        self::assertSame(1, CodeNativeGateway::$asked);
        self::assertCount(1, PaymentInvoice::query()->where(['gateway' => 'CodeNative'])->fetchAll());
    }

    public function test_a_code_held_without_an_invoice_is_never_asked_again(): void
    {
        // The gateway answered, then the process died before the invoice: the claim row stays.
        db()
            ->insert('payment_redeemed_codes')
            ->values([
                'gateway' => 'CodeNative',
                'code_hash' => hash('sha256', 'GOOD30'),
                'transaction_id' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ])
            ->run();

        try {
            $this->codes->redeem($this->sandbox->gateway, 'GOOD30');
            self::fail('a held code is refused');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.used'), $e->getMessage());
        }

        self::assertSame(0, CodeNativeGateway::$asked);
        self::assertSame([], PaymentInvoice::query()->where(['gateway' => 'CodeNative'])->fetchAll());
    }

    public function test_a_driver_failure_releases_the_code_and_is_audited(): void
    {
        for ($try = 1; $try <= 2; ++$try) {
            try {
                $this->codes->redeem($this->sandbox->gateway, 'CRASH1');
                self::fail('the driver failed');
            } catch (RuntimeException $e) {
                self::assertSame('driver crashed', $e->getMessage());
            }
        }

        self::assertSame(2, CodeNativeGateway::$asked, 'a failed question does not hold the code');
        self::assertSame(
            [],
            db()->select()->from('payment_redeemed_codes')->where('gateway', 'CodeNative')->fetchAll(),
        );
        self::assertSame([], PaymentInvoice::query()->where(['gateway' => 'CodeNative'])->fetchAll());
        self::assertNotSame(
            [],
            db()->select()->from('audit_logs')->where('action', 'payment.code.not_credited')->fetchAll(),
        );
        db()->delete('audit_logs', ['action' => 'payment.code.not_credited'])->run();
    }

    public function test_a_code_paid_before_the_claim_table_is_refused(): void
    {
        $old = payments()->processor()->createInvoice('CodeNative', '20', null, 'EUR');
        app(InvoiceStates::class)->pending($old->id, 'code:' . hash('sha256', 'GOOD20'));
        payments()->processor()->setInvoiceAsPaidManually($old->transactionId);

        try {
            $this->codes->redeem($this->sandbox->gateway, 'GOOD20');
            self::fail('a code credited before is refused');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.used'), $e->getMessage());
        }
        self::assertSame(0, CodeNativeGateway::$asked);
    }

    public function test_two_processes_with_one_code_at_the_same_instant_credit_once(): void
    {
        $startAt = (string) ( microtime(true) + 2.0 );
        $procs = [];
        $pipes = [];
        $users = [$this->user->id, $this->otherUser()->id, $this->otherUser()->id];
        foreach ($users as $i => $userId) {
            $procs[$i] = proc_open(
                [PHP_BINARY, __DIR__ . '/Fixtures/code-race-worker.php', $startAt, (string) $userId, 'GOOD50'],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $out[$i] = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            $out[$i] = $out[$i] !== '' ? $out[$i] : 'no output: ' . $err;
        }

        $credited = array_values(array_filter($out, static fn(string $line): bool => str_starts_with($line, 'ok:')));
        self::assertCount(1, $credited, implode(' | ', $out));
        self::assertCount(1, PaymentInvoice::query()->where(['gateway' => 'CodeNative'])->fetchAll());
        $paid = db()
            ->select()
            ->from('balance_histories')
            ->where('user_id', 'IN', new \Cycle\Database\Injection\Parameter($users))
            ->fetchAll();
        self::assertCount(1, $paid);
    }

    public function test_an_unbound_code_currency_refuses_before_the_gateway_is_asked(): void
    {
        $eur = Currency::findOne(['code' => 'EUR']);
        self::assertInstanceOf(Currency::class, $eur);
        $eur->paymentGateways = array_values(array_filter(
            $eur->paymentGateways,
            fn($gateway): bool => $gateway !== $this->sandbox->gateway,
        ));
        $eur->save();

        self::assertSame(
            t('lk_code.config_currency', ['currency' => 'EUR']),
            $this->codes->refusal($this->sandbox->gateway),
        );
        try {
            $this->codes->redeem($this->sandbox->gateway, 'GOOD10');
            self::fail('an unbound code currency closes codes');
        } catch (PaymentException $e) {
            self::assertSame(__('lk_code.closed'), $e->getMessage());
        }

        self::assertSame(0, CodeNativeGateway::$asked);
        self::assertSame(
            [],
            db()->select()->from('payment_redeemed_codes')->where('gateway', 'CodeNative')->fetchAll(),
        );
    }

    public function test_the_admin_cannot_switch_on_a_code_gateway_with_a_fee_or_without_its_currency(): void
    {
        $gateway = $this->sandbox->gateway;
        $eurId = Currency::findOne(['code' => 'EUR'])?->id;

        $errors = ( new GatewaySaver() )->save($gateway, [
            'name' => $gateway->name,
            'settings__key' => 'phpunit-code-key',
            'enabled' => '1',
            'fee' => '5',
            'currencies' => [$eurId],
        ]);
        self::assertSame(['_form' => __('lk_code.config_fee')], $errors);
        self::assertFalse(
            (bool) db()
                ->select('enabled')
                ->from('payment_gateways')
                ->where('id', $gateway->id)
                ->fetchAll()[0]['enabled'],
        );

        $errors = ( new GatewaySaver() )->save($gateway, [
            'name' => $gateway->name,
            'settings__key' => 'phpunit-code-key',
            'enabled' => '1',
            'fee' => '0',
            'currencies' => [$this->sandbox->currencyOf('RUB')->id],
        ]);
        self::assertSame(['_form' => t('lk_code.config_currency', ['currency' => 'EUR'])], $errors);
        self::assertFalse(
            (bool) db()
                ->select('enabled')
                ->from('payment_gateways')
                ->where('id', $gateway->id)
                ->fetchAll()[0]['enabled'],
        );

        self::assertSame(
            [],
            ( new GatewaySaver() )->save($gateway, [
                'name' => $gateway->name,
                'settings__key' => 'phpunit-code-key',
                'enabled' => '1',
                'fee' => '0',
                'currencies' => [$eurId],
            ]),
        );
        self::assertTrue(
            (bool) db()
                ->select('enabled')
                ->from('payment_gateways')
                ->where('id', $gateway->id)
                ->fetchAll()[0]['enabled'],
        );
    }

    private function otherUser(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Codes Other';
        $user->email = 'phpunit_codes_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();
        $this->others[] = $user->id;

        return $user;
    }
}
