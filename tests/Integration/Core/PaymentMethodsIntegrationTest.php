<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Payment\Handlers\ToggleGatewayAction;
use Flute\Admin\Packages\Payment\Support\GatewaySaver;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Controllers\PaymentFormController;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\PaymentMethod;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Recipients\AccountRecipientResolver;
use Flute\Core\Modules\Payments\Wire\PaymentAmountResolver;
use Flute\Core\Modules\Payments\Wire\PaymentFormPresenter;
use Flute\Core\Modules\Payments\Wire\PurchaseAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\MethodsNativeGateway;
use Flute\Tests\Support\Payments\GatewayContractTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Payment methods in one gateway: the owner's selection and order, the window's buttons, refusals outside limits. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PaymentMethodsIntegrationTest extends GatewayContractTestCase
{
    private const SECRET = 'phpunit-methods-secret';

    protected function driverClass(): string
    {
        return MethodsNativeGateway::class;
    }

    protected function settings(): array
    {
        return ['secret' => self::SECRET];
    }

    protected function paidNotification(string $transactionId, string $amount, string $method): FluteRequest
    {
        return $this->sandbox->notification([
            'tx' => $transactionId,
            'amount' => $amount,
            'sign' => md5($transactionId . ':' . $amount . ':' . self::SECRET),
        ], $method);
    }

    protected function forgedNotification(string $transactionId, string $amount): FluteRequest
    {
        return $this->sandbox->notification(['tx' => $transactionId, 'amount' => $amount, 'sign' => md5('forged')]);
    }

    public function test_the_owner_turns_methods_on_in_order_and_an_unknown_id_is_not_kept(): void
    {
        $gateway = $this->sandbox->gateway;
        self::assertSame([], PaymentMethods::enabled($gateway), 'none turned on — one button, as before');
        self::assertSame(['card'], $this->sandbox->driver->definition()->methods, 'string kinds stay for the wizard');

        $rub = $this->sandbox->currencyOf('RUB')->id;
        $errors = ( new GatewaySaver() )->save($gateway, [
            'name' => $gateway->name,
            'settings__secret' => self::SECRET,
            'currencies' => [$rub],
            'methods' => ['wallet', 'nope', 'card'],
        ]);

        self::assertSame([], $errors);
        self::assertSame(['wallet', 'card'], $gateway->methods);
        self::assertSame(['wallet', 'card'], $this->ids(PaymentMethods::enabled($gateway)));
        self::assertSame(['wallet', 'card'], array_keys(PaymentFormPresenter::methods($gateway, 'RUB')));

        ( new GatewaySaver() )->save($gateway, [
            'name' => $gateway->name,
            'settings__secret' => self::SECRET,
            'currencies' => [$rub],
            'methods__present' => '1',
        ]);
        self::assertNull($gateway->methods, 'emptied — back to one button');
    }

    public function test_a_guest_window_asks_whose_balance_instead_of_reading_not_configured(): void
    {
        self::assertFalse(user()->isLoggedIn());
        config()->set('lk.guest_topup', true);
        // What the provider registers outside the console.
        app(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_RECIPIENT, AccountRecipientResolver::class, 20);
        // A window with something to pay by: the test's gateway in a currency of the site.
        $currency = $this->sandbox->currencyOf('RUB');
        $currency->addPayment($this->sandbox->gateway);
        $currency->save();
        $this->sandbox->gateway->enabled = true;
        $this->sandbox->gateway->save();
        cache()->delete('flute.currencies');

        $data = app(PaymentFormPresenter::class)->build(true);
        self::assertNotSame([], $data['recipientTargets']);

        $html = view('flute::partials.payments.form', $data + ['mode' => 'modal'])->render();
        self::assertStringContainsString('data-lk-recipient', $html);
        self::assertStringNotContainsString((string) __('lk.payments_not_configured'), $html);
    }

    public function test_the_purchase_refuses_a_method_that_is_off_or_out_of_its_limits(): void
    {
        $this->turnOn(['card', 'wallet']);
        user()->setCurrentUser($this->sandbox->invoice()->user);
        $purchase = new PurchaseAction(new PaymentAmountResolver([
            'RUB' => [
                'exchange_rate' => 1.0,
                'minimum' => 1.0,
                'gateways' => [MethodsNativeGateway::ID => ['fee' => 0.0, 'bonus' => 0.0, 'minimum' => null]],
            ],
        ]));
        $buy = static fn(string $method, string $amount) => $purchase(PageContext::permissive([
            'gateway' => MethodsNativeGateway::ID,
            'currency' => 'RUB',
            'amount' => $amount,
            'method' => $method,
            'agree' => '1',
        ]));

        foreach ([['fast', '100'], ['nope', '100'], ['card', '5'], ['wallet', '600']] as [$method, $amount]) {
            $result = $buy($method, $amount);
            self::assertFalse($result->isOk(), "{$method} for {$amount}");
            self::assertSame('flute:form.errors', $result->operations()[0]['event']);
            self::assertArrayHasKey('gateway', $result->operations()[0]['payload']['errors']);
        }
    }

    public function test_start_hands_the_saved_method_to_the_driver_and_a_stale_one_to_nobody(): void
    {
        $this->turnOn(['card', 'wallet']);

        self::assertSame('card', $this->methodAtStart('card', '100.00'));
        self::assertSame('', $this->methodAtStart('card', '5.00'), 'below the method minimum');
        self::assertSame('', $this->methodAtStart('fast', '100.00'), 'not turned on');
        self::assertSame('', $this->methodAtStart(null, '100.00'));
    }

    public function test_a_method_keeps_its_own_fee_and_bonus_and_the_invoice_keeps_what_it_was_created_with(): void
    {
        $gateway = $this->sandbox->gateway;
        $rub = $this->sandbox->currencyOf('RUB')->id;
        $save = static fn(array $extra): array => ( new GatewaySaver() )->save($gateway, [
            'name' => $gateway->name,
            'settings__secret' => self::SECRET,
            'currencies' => [$rub],
            'methods' => ['wallet', 'card'],
        ] + $extra);

        self::assertArrayHasKey('method_fee__card', $save(['method_fee__card' => 'abc']));
        self::assertSame(
            [],
            $save(['method_fee__card' => '2.5', 'method_bonus__card' => '10', 'method_fee__wallet' => '']),
        );
        self::assertSame(['wallet', ['id' => 'card', 'fee' => 2.5, 'bonus' => 10.0]], $gateway->methods);
        self::assertSame(['wallet', 'card'], $this->ids(PaymentMethods::enabled($gateway)));
        self::assertSame(['fee' => 2.5, 'bonus' => 10.0], PaymentMethods::rates($gateway, 'card'));
        self::assertSame(
            ['fee' => 0.0, 'bonus' => 0.0],
            PaymentMethods::rates($gateway, 'wallet'),
            'the gateway rates',
        );
        $window = PaymentFormPresenter::methods($gateway, 'RUB');
        self::assertSame([2.5, 10.0], [$window['card']['fee'], $window['card']['bonus']]);
        self::assertSame(['fee' => 2.5, 'bonus' => 10.0], PaymentMethods::stamp($gateway, 'card'));
        self::assertSame(['fee' => 0.0], PaymentMethods::stamp($gateway, null), 'no method — the gateway fee of today');

        $invoice = $this->sandbox->invoice('100.00');
        $invoice->setAdditional(['method' => 'card'] + PaymentMethods::stamp($gateway, 'card'));
        $invoice->save();

        // The owner changes the rates later: the payer still pays and gets what the window showed.
        $gateway->fee = 7.0;
        $gateway->methods = ['wallet', ['id' => 'card', 'fee' => 9, 'bonus' => 0]];
        $gateway->save();

        self::assertSame('102.50', app(GatewayCheckout::class)->reference($invoice, $gateway)->amount->decimal());
        $tx = (string) $invoice->transactionId;
        $this->sandbox->deliver($this->sandbox->notification([
            'tx' => $tx,
            'amount' => '102.50',
            'via' => 'card',
            'sign' => md5($tx . ':102.50:card:' . self::SECRET),
        ]));
        self::assertTrue($this->sandbox->isPaid($invoice));
        self::assertEqualsWithDelta(110.0, $this->sandbox->balance($invoice), 0.001, 'base + the 10 % method bonus');
    }

    public function test_an_enabled_gateway_is_not_saved_without_a_currency(): void
    {
        $gateway = $this->sandbox->gateway;
        self::assertTrue($gateway->enabled);
        $rub = $this->sandbox->currencyOf('RUB')->id;
        $save = static fn(array $extra): array => ( new GatewaySaver() )->save($gateway, [
            'name' => $gateway->name,
            'settings__secret' => self::SECRET,
        ] + $extra);
        self::assertSame([], $save(['currencies' => [$rub]]));

        $refusal = ['currencies' => __('admin-payment.errors.currency_required')];
        self::assertSame($refusal, $save(['currencies' => []]), 'the edit form carries no enabled');
        self::assertSame($refusal, $save(['currencies' => [], 'enabled' => '1']));
        self::assertSame(1, $this->boundCurrencies(), 'the saved currency stays');
    }

    public function test_a_disabled_gateway_saves_without_a_currency(): void
    {
        $gateway = $this->sandbox->gateway;

        self::assertSame(
            [],
            ( new GatewaySaver() )->save($gateway, [
                'name' => $gateway->name,
                'settings__secret' => self::SECRET,
                'enabled' => '0',
                'currencies' => [],
            ]),
        );
        self::assertFalse($gateway->enabled);
        self::assertSame(0, $this->boundCurrencies());

        ( new ToggleGatewayAction() )(PageContext::permissive(['id' => $gateway->id]));
        self::assertFalse(PaymentGateway::findByPK($gateway->id)->enabled, 'the switch refuses it too');
    }

    public function test_json_purchase_refuses_a_method_that_is_off(): void
    {
        $this->turnOn(['card']);
        user()->setCurrentUser($this->sandbox->invoice()->user);
        $answer = ( new PaymentFormController() )->purchase(FluteRequest::create('/api/lk/purchase', 'POST', [
            'gateway' => MethodsNativeGateway::ID,
            'currency' => 'RUB',
            'amount' => '100',
            'method' => 'wallet',
            'agree' => '1',
        ]));

        self::assertSame(422, $answer->getStatusCode());
        self::assertSame('gateway', json_decode((string) $answer->getContent(), true)['field'] ?? null);
    }

    private function boundCurrencies(): int
    {
        return db()
            ->select()
            ->from('currency_payment_gateways')
            ->where('paymentGateway_id', $this->sandbox->gateway->id)
            ->count();
    }

    /** @param list<string> $ids */
    private function turnOn(array $ids): void
    {
        $this->sandbox->gateway->methods = $ids;
        $this->sandbox->gateway->save();
    }

    private function methodAtStart(?string $method, string $amount): string
    {
        $invoice = $this->sandbox->invoice($amount);
        if ($method !== null) {
            $invoice->setAdditional(['method' => $method]);
            $invoice->save();
        }
        parse_str((string) parse_url((string) $this->sandbox->start($invoice)->url, PHP_URL_QUERY), $query);

        return (string) ( $query['m'] ?? '' );
    }

    /**
     * @param list<PaymentMethod> $methods
     * @return list<string>
     */
    private function ids(array $methods): array
    {
        return array_map(static fn(PaymentMethod $m): string => $m->id, $methods);
    }
}
