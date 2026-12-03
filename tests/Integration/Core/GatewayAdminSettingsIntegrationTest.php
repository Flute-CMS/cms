<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Currency\Support\NormalizesCurrencyInput;
use Flute\Admin\Packages\Payment\Handlers\AddGatewayCurrencyAction;
use Flute\Admin\Packages\Payment\Handlers\CheckGatewayAction;
use Flute\Admin\Packages\Payment\Pages\GatewayAddPage;
use Flute\Admin\Packages\Payment\Pages\GatewayEditPage;
use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\GatewayCurrencies;
use Flute\Admin\Packages\Payment\Support\GatewayProbe;
use Flute\Admin\Packages\Payment\Support\GatewaySaver;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\AdminNativeGateway;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Fixtures\TestPaymentDriver;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

/**
 * Admin side of a gateway driver: the settings form comes from its declaration, and a secret never travels back.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GatewayAdminSettingsIntegrationTest extends IntegrationTestCase
{
    private const NATIVE = AdminNativeGateway::ID;
    private const LEGACY = 'PHPUnitLegacy';
    private const PIN = 'pin-5ecr3t-91';

    /** @var list<int> */
    private array $createdCurrencies = [];

    public function test_a_first_currency_follows_the_site_language(): void
    {
        $this->boot();

        foreach (['ru' => 'RUB', 'uk' => 'UAH', 'en' => 'USD'] as $locale => $code) {
            config()->set('lang.locale', $locale);
            self::assertSame($code, GatewayAddDraft::defaultCurrency(), $locale);
        }
    }

    public function test_gateway_is_saved_from_declared_settings_and_a_blank_secret_keeps_the_saved_one(): void
    {
        $this->boot();

        try {
            self::assertSame('Admin Native Pay', PaymentProviders::drivers()[self::NATIVE] ?? null);

            $gateway = $this->native(['settings__leftover' => 'not declared', 'settings__testMode' => '1']);

            self::assertEquals(
                ['merchant' => 'm-1', 'pin' => self::PIN, 'retries' => null, 'algo' => 'md5', 'testMode' => true],
                $gateway->getSettings(),
                'only declared settings are stored',
            );
            self::assertStringNotContainsString(self::PIN, $gateway->additional, 'settings are encrypted at rest');
            self::assertArrayNotHasKey(
                self::NATIVE,
                PaymentProviders::drivers(),
                'a connected provider is not offered',
            );

            $errors = ( new GatewaySaver() )->save($gateway, $this->input([
                'settings__merchant' => 'm-2',
                'settings__pin' => '',
                'settings__testMode' => '0',
            ]));

            self::assertSame([], $errors);
            $gateway = $this->reload($gateway);
            $settings = $gateway->getSettings();
            self::assertSame('m-2', $settings['merchant']);
            self::assertSame(self::PIN, $settings['pin'], 'an empty secret input keeps the saved secret');
            self::assertFalse($settings['testMode']);

            // A key written before the driver stopped declaring it goes away on the next save.
            $gateway->setSettings(['oldSecret' => 'stale'] + $settings);
            $gateway->saveOrFail();
            ( new GatewaySaver() )->save($gateway, $this->input(['settings__pin' => '']));
            $gateway = $this->reload($gateway);
            self::assertArrayNotHasKey('oldSecret', $gateway->getSettings());
            self::assertSame(self::PIN, $gateway->getSettings()['pin']);

            ( new GatewaySaver() )->save($gateway, $this->input(['settings__pin' => 'new-pin']));
            self::assertSame('new-pin', $this->reload($gateway)->getSettings()['pin']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_declared_rules_refuse_bad_settings_and_nothing_is_saved(): void
    {
        $this->boot();

        try {
            $saver = new GatewaySaver();

            [$none, $missing] = $saver->create($this->input(['settings__merchant' => '', 'settings__pin' => '']));
            self::assertNull($none);
            self::assertSame(['settings__merchant', 'settings__pin'], array_keys($missing));

            [, $wrong] = $saver->create($this->input(['settings__retries' => 'many', 'settings__algo' => 'crc32']));
            self::assertSame(['settings__retries', 'settings__algo'], array_keys($wrong));

            self::assertNull(PaymentGateway::findOne(['adapter' => self::NATIVE]));
        } finally {
            $this->cleanup();
        }
    }

    public function test_currency_the_driver_cannot_charge_in_cannot_be_bound(): void
    {
        $this->boot();

        try {
            $rub = $this->currency('RUB');
            $eur = $this->currency('EUR');
            $usdt = $this->currency('USDT');

            self::assertNull(GatewayCurrencies::refusal(self::NATIVE, 'rub'));
            self::assertStringContainsString('EUR', (string) GatewayCurrencies::refusal(self::NATIVE, 'EUR'));
            self::assertStringContainsString('RUB, USD', (string) GatewayCurrencies::refusal(self::NATIVE, 'EUR'));
            self::assertStringContainsString('ISO 4217', (string) GatewayCurrencies::refusal(self::NATIVE, 'USDT'));
            self::assertNull(GatewayCurrencies::refusal(self::LEGACY, 'USDT'), 'a legacy driver takes any currency');

            $saver = new GatewaySaver();

            [$none, $errors] = $saver->create($this->input(['currencies' => [$rub->id, $eur->id]]));
            self::assertNull($none);
            self::assertStringContainsString('EUR', $errors['_form'] ?? '');

            $gateway = $this->native(['currencies' => [$rub->id]]);
            self::assertSame(['RUB'], $this->boundCodes($gateway));

            $errors = $saver->save($gateway, $this->input(['currencies' => [$rub->id, $usdt->id]]));
            self::assertStringContainsString('USDT', $errors['currencies'] ?? '');
            self::assertSame(['RUB'], $this->boundCodes($gateway), 'a refused save binds nothing');

            [$legacy, $errors] = $saver->create([
                'adapter' => self::LEGACY,
                'name' => 'PHPUnit Legacy',
                'settings__shopId' => 'shop-1',
                'currencies' => [$usdt->id],
            ]);
            self::assertSame([], $errors);
            self::assertSame(['USDT'], $this->boundCodes($legacy));
        } finally {
            $this->cleanup();
        }
    }

    public function test_wizard_offers_and_accepts_only_currencies_the_driver_charges_in(): void
    {
        $this->boot();

        try {
            $rub = $this->currency('RUB');
            $eur = $this->currency('EUR');
            $step = new AddGatewayCurrencyAction();
            $post = static fn(array $input): ActionResult => $step(
                new PageContext(['driver' => self::NATIVE] + $input, [], static fn(): bool => true),
            );

            $refused = $post(['currencies' => [(string) $eur->id]]);
            self::assertFalse($refused->isOk());
            self::assertStringContainsString('EUR', (string) json_encode($refused->operations()));

            $created = $post(['new_code' => 'usdt']);
            self::assertFalse($created->isOk());
            self::assertStringContainsString(
                'ISO 4217',
                (string) json_encode($created->operations(), JSON_UNESCAPED_UNICODE),
            );
            self::assertNull(Currency::findOne(['code' => 'USDT']), 'a refused currency is not created');

            $accepted = $post(['currencies' => [(string) $rub->id]]);
            self::assertTrue($accepted->isOk());
            self::assertStringContainsString('step=keys', (string) $accepted->getLocation());

            $page = new GatewayAddPage();
            $currencyStep = (string) json_encode(
                $page->schema(
                    new PageContext(['step' => 'currency', 'driver' => self::NATIVE], [], static fn(): bool => true),
                )->toArray(),
                JSON_UNESCAPED_UNICODE,
            );
            self::assertStringContainsString('"' . $rub->id . '":"RUB"', $currencyStep);
            self::assertStringNotContainsString('"EUR"', $currencyStep, 'an unsupported currency is not offered');

            $keysStep = (string) json_encode(
                $page->schema(new PageContext(['step' => 'keys'], [], static fn(): bool => true))->toArray(),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
            self::assertStringContainsString('"name":"settings__pin"', $keysStep);
            self::assertStringContainsString('/api/payments/' . self::NATIVE . '/webhook', $keysStep);

            $form = new class {
                use NormalizesCurrencyInput;

                /** @param list<int> $gatewayIds */
                public function ask(array $gatewayIds, string $code): ?string
                {
                    return $this->gatewayRefusal($gatewayIds, $code);
                }
            };
            $gateway = $this->native();
            self::assertNull($form->ask([$gateway->id], 'USD'));
            self::assertStringContainsString('EUR', (string) $form->ask([$gateway->id], 'EUR'));
        } finally {
            GatewayAddDraft::clear();
            $this->cleanup();
        }
    }

    public function test_fee_bonus_and_minimum_outside_the_column_are_field_errors_and_nothing_is_saved(): void
    {
        $this->boot();

        try {
            $gateway = $this->native(['fee' => '2.5', 'bonus' => '5', 'minimum_amount' => '10']);
            $saver = new GatewaySaver();

            foreach ([
                'fee' => ['1000', '-1', 'abc'],
                'bonus' => ['999.995', '-0.01'],
                'minimum_amount' => ['100000000', '-5'],
            ] as $field => $values) {
                foreach ($values as $value) {
                    $errors = $saver->save($gateway, $this->input([$field => $value]));

                    self::assertSame([$field], array_keys($errors), "{$field} = {$value}");
                    self::assertStringContainsString('999', $errors[$field], 'the message names the range');
                }
            }

            [$created, $errors] = $saver->create($this->input([
                'adapter' => self::LEGACY,
                'name' => 'x',
                'fee' => '1000',
            ]));
            self::assertNull($created);
            self::assertSame(['fee'], array_keys($errors));

            $stored = $this->reload($gateway);
            self::assertSame(2.5, $stored->fee);
            self::assertSame(5.0, $stored->bonus);
            self::assertSame(10.0, $stored->minimumAmount);

            self::assertSame(
                [],
                $saver->save($stored, $this->input([
                    'fee' => '999.99',
                    'bonus' => '',
                    'minimum_amount' => '99999999.99',
                ])),
            );
            $stored = $this->reload($stored);
            self::assertSame(999.99, $stored->fee);
            self::assertSame(0.0, $stored->bonus);
            self::assertSame(99_999_999.99, $stored->minimumAmount);
        } finally {
            $this->cleanup();
        }
    }

    public function test_wizard_refuses_a_new_currency_minimum_outside_the_column(): void
    {
        $this->boot();

        try {
            $step = new AddGatewayCurrencyAction();

            foreach (['100000000', '-1', 'abc'] as $minimum) {
                $result = $step(
                    new PageContext(
                        ['driver' => self::LEGACY, 'new_code' => 'XTS', 'new_rate' => '1', 'new_minimum' => $minimum],
                        [],
                        static fn(): bool => true,
                    ),
                );

                self::assertFalse($result->isOk(), $minimum);
                self::assertArrayHasKey('new_minimum', $result->operations()[0]['payload']['errors']);
                self::assertNull(Currency::findOne(['code' => 'XTS']), 'a refused currency is not created');
            }
        } finally {
            db()->delete('currencies', ['code' => 'XTS'])->run();
            $this->cleanup();
        }
    }

    public function test_taken_provider_and_taken_name_are_named_instead_of_failing_on_the_insert(): void
    {
        $this->boot();

        try {
            $saver = new GatewaySaver();
            $gateway = $this->native();

            [$none, $errors] = $saver->create($this->input(['name' => 'PHPUnit Another']));
            self::assertNull($none);
            self::assertSame(['_form'], array_keys($errors));
            self::assertStringContainsString($gateway->name, $errors['_form']);

            [$legacy] = $saver->create([
                'adapter' => self::LEGACY,
                'name' => 'PHPUnit Legacy',
                'settings__shopId' => 'shop-1',
            ]);
            self::assertInstanceOf(PaymentGateway::class, $legacy);

            self::assertSame(
                ['name'],
                array_keys($saver->save($gateway, $this->input(['name' => 'PHPUnit Legacy']))),
                'renaming onto another gateway is a field error, not a database exception',
            );
            self::assertSame('PHPUnit Admin Native', $this->reload($gateway)->name);
        } finally {
            $this->cleanup();
        }
    }

    public function test_gateway_page_is_built_from_the_declaration_and_never_carries_the_secret(): void
    {
        $this->boot();

        try {
            $gateway = $this->native(['settings__testMode' => '1']);
            $page = new GatewayEditPage();
            $ctx = $this->ctx($gateway);
            $json = $this->json($page, $ctx);

            foreach (['merchant', 'pin', 'retries', 'algo', 'testMode'] as $key) {
                self::assertStringContainsString('"name":"settings__' . $key . '"', $json);
            }
            self::assertStringContainsString('"type":"password"', $json);
            self::assertStringNotContainsString(self::PIN, $json);
            self::assertStringContainsString('/api/payments/' . self::NATIVE . '/webhook', $json);
            self::assertStringContainsString('admin-payment.integration.webhook_hint_get', $json);
            self::assertStringContainsString('https://docs.example.test/keys', $json);
            self::assertStringContainsString('"gateway-test-mode"', $json, 'test mode is called out');
            self::assertStringContainsString('"action":"checkGateway"', $json);
            self::assertStringContainsString('RUB, USD', $json, 'the currency field names what the driver accepts');
            self::assertNotNull($page->actions($ctx)->get('checkGateway'));

            $html = AdminUI::renderer()->render($page->schema($ctx));
            self::assertStringContainsString('name="settings__pin"', $html);
            self::assertStringContainsString('type="password"', $html);
            self::assertStringContainsString('data-flute-action="checkGateway"', $html);
            self::assertStringContainsString('data-flute-copy="', $html, 'the webhook address has a copy button');
            self::assertStringNotContainsString(self::PIN, $html);

            ( new GatewaySaver() )->save($gateway, $this->input(['settings__testMode' => '0']));
            self::assertStringNotContainsString('"gateway-test-mode"', $this->json($page, $ctx));
        } finally {
            $this->cleanup();
        }
    }

    public function test_legacy_gateway_page_keeps_its_guessed_form_and_its_old_address(): void
    {
        $this->boot();

        try {
            [$legacy] = ( new GatewaySaver() )->create([
                'adapter' => self::LEGACY,
                'name' => 'PHPUnit Legacy',
                'settings__shopId' => 'shop-1',
                'settings__extra' => 'kept as before',
            ]);
            self::assertInstanceOf(PaymentGateway::class, $legacy);
            self::assertSame(['shopId' => 'shop-1', 'extra' => 'kept as before'], $legacy->getSettings());

            $json = $this->json(new GatewayEditPage(), $this->ctx($legacy));

            self::assertStringContainsString('"name":"settings__shopId"', $json);
            self::assertStringContainsString('"name":"settings__extra"', $json);
            self::assertStringContainsString('/api/lk/handle/' . self::LEGACY, $json);
            self::assertStringNotContainsString('checkGateway"', $json);
            self::assertStringNotContainsString('settings__testMode', $json);
            self::assertStringNotContainsString('gateway-docs', $json);
        } finally {
            $this->cleanup();
        }
    }

    public function test_keys_are_checked_live_without_leaking_them_and_presses_are_limited(): void
    {
        $this->boot();

        try {
            $gateway = $this->native();
            $ctx = PageContext::permissive(['id' => $gateway->id]);
            $check = new CheckGatewayAction();

            AdminNativeGateway::$check = static fn(): ?string => null;
            $accepted = $check(PageContext::permissive([
                'id' => $gateway->id,
                'settings__pin' => 'typed-' . self::PIN,
            ]));
            self::assertSame('success', $this->toast($accepted)['type']);
            self::assertTrue($accepted->hasDedicatedAudit(), 'the posted input is never snapshotted');

            AdminNativeGateway::$check = static fn(): string => 'key ' . self::PIN . ' was refused';
            $refused = $this->toast($check($ctx));
            self::assertSame('error', $refused['type']);
            self::assertStringNotContainsString(self::PIN, $refused['message']);
            self::assertStringContainsString('***', $refused['message']);

            AdminNativeGateway::$check = static function (): never {
                throw new RuntimeException('connection failed for pin ' . self::PIN);
            };
            $unreachable = $this->toast($check($ctx));
            self::assertSame('warning', $unreachable['type']);
            self::assertStringNotContainsString(self::PIN, $unreachable['message']);

            $rows = ( new GatewayProbe() )->run($gateway);
            self::assertSame('ok', $this->check($rows, 'builds')['status'], 'no Omnipay gateway is built');
            self::assertSame('warn', $this->check($rows, 'credentials')['status']);

            $types = [];
            for ($i = 0; $i < GatewayProbe::CHECKS_PER_MINUTE; $i++) {
                $types[] = $this->toast($check($ctx))['type'];
            }
            $calls = AdminNativeGateway::$checks;
            self::assertContains('error', $types, 'the limit is reached within one more round of presses');
            $limited = $check($ctx);
            self::assertSame($calls, AdminNativeGateway::$checks, 'a limited press does not call the provider');
            self::assertTrue($limited->hasDedicatedAudit());

            $audit = AuditLog::query()
                ->where(['action' => 'admin.payment.gateway_checked', 'entityId' => (string) $gateway->id])
                ->fetchAll();
            self::assertNotSame([], $audit);
            foreach ($audit as $entry) {
                $recorded = (string) json_encode($entry->payload ?? $entry);
                self::assertStringNotContainsString(self::PIN, $recorded);
                self::assertStringContainsString('outcome', $recorded);
                $entry->delete();
            }
        } finally {
            $this->cleanup();
        }
    }

    private function boot(): void
    {
        $app = $this->bootApp('/admin/payment/gateways');
        $app->get(DatabaseConnection::class)->getOrm();
        $app->get(SurfaceRegistry::class)->add(SurfaceKeys::PAYMENT_GATEWAY, new AdminNativeGateway());
        $app->get(PaymentDriverFactory::class)->register(self::LEGACY, TestPaymentDriver::class);
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        template()->addNamespace('admin-payment', path('app/Core/Modules/Admin/Packages/Payment/Resources/views'));
        // A driver's short closed set renders as segments — an admin kit component the panel registers at boot.
        template()
            ->getBlade()
            ->compiler()
            ->component('Core.Modules.Admin.Resources.views.components.fields.buttongroup', 'fields.buttongroup');

        AdminNativeGateway::$check = null;
        AdminNativeGateway::$checks = 0;
        $this->cleanup();
    }

    /** @param array<string, mixed> $overrides */
    private function native(array $overrides = []): PaymentGateway
    {
        [$gateway, $errors] = ( new GatewaySaver() )->create($this->input($overrides));

        self::assertSame([], $errors);
        self::assertInstanceOf(PaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return $overrides
        + [
            'adapter' => self::NATIVE,
            'name' => 'PHPUnit Admin Native',
            'settings__merchant' => 'm-1',
            'settings__pin' => self::PIN,
            'settings__retries' => '',
            'settings__algo' => 'md5',
            'currencies' => [],
        ];
    }

    private function reload(PaymentGateway $gateway): PaymentGateway
    {
        orm()->getHeap()->clean();
        $fresh = PaymentGateway::findByPK($gateway->id);
        self::assertInstanceOf(PaymentGateway::class, $fresh);

        return $fresh;
    }

    private function ctx(PaymentGateway $gateway): PageContext
    {
        return new PageContext(['id' => $gateway->id], ['id' => (string) $gateway->id], static fn(): bool => true);
    }

    private function json(GatewayEditPage $page, PageContext $ctx): string
    {
        return (string) json_encode($page->schema($ctx)->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{message: string, type: string} */
    private function toast(ActionResult $result): array
    {
        foreach ($result->operations() as $operation) {
            if ($operation['event'] === 'flute:toast') {
                return $operation['payload'];
            }
        }

        self::fail('The action answered without a toast.');
    }

    /**
     * @param list<array{label: string, status: string, detail?: string}> $rows
     * @return array{label: string, status: string, detail?: string}
     */
    private function check(array $rows, string $name): array
    {
        foreach ($rows as $row) {
            if (str_ends_with($row['label'], '.' . $name)) {
                return $row;
            }
        }

        self::fail("The probe has no [{$name}] row.");
    }

    private function currency(string $code): Currency
    {
        $currency = Currency::findOne(['code' => $code]);
        if ($currency instanceof Currency) {
            return $currency;
        }

        $currency = new Currency();
        $currency->code = $code;
        $currency->minimum_value = 1.0;
        $currency->exchange_rate = 1.0;
        $currency->save();
        $this->createdCurrencies[] = $currency->id;

        return $currency;
    }

    /** @return list<string> */
    private function boundCodes(PaymentGateway $gateway): array
    {
        $codes = db()
            ->select('c.code')
            ->from('currency_payment_gateways AS p')
            ->innerJoin('currencies', 'c')
            ->on('c.id', 'p.currency_id')
            ->where('p.paymentGateway_id', $gateway->id)
            ->orderBy('c.code')
            ->fetchAll();

        return array_map(static fn(array $row): string => (string) $row['code'], $codes);
    }

    private function cleanup(): void
    {
        $db = db();
        $ids = $db
            ->select('id')
            ->from('payment_gateways')
            ->where('adapter', 'IN', new \Cycle\Database\Injection\Parameter([self::NATIVE, self::LEGACY]))
            ->fetchAll();

        foreach ($ids as $row) {
            $db->delete('currency_payment_gateways', ['paymentGateway_id' => (int) $row['id']])->run();
            $db->delete('payment_gateways', ['id' => (int) $row['id']])->run();
        }
        foreach ($this->createdCurrencies as $id) {
            $db->delete('currency_payment_gateways', ['currency_id' => $id])->run();
            $db->delete('currencies', ['id' => $id])->run();
        }
        $this->createdCurrencies = [];
        $db->delete('currencies', ['code' => 'USDT'])->run();

        cache()->delete('flute.payment_gateways');
        cache()->delete('flute.currencies');
    }
}
