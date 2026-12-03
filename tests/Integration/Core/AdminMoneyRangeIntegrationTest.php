<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Currency\Handlers\SaveCurrencyAction;
use Flute\Admin\Packages\Currency\Handlers\UpdateCurrencyAction;
use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Packages\Payment\Support\PromoSaver;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resources\Entity\CurrencyResource;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A number the column cannot hold is a field error in the currency and promo forms:
 * nothing is clamped and nothing is saved.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminMoneyRangeIntegrationTest extends IntegrationTestCase
{
    private const CODE = 'XTS';

    private const PROMO = 'PHPUNIT_RANGE';

    /** @var list<object> */
    private array $created = [];

    public function test_currency_form_refuses_numbers_outside_the_columns(): void
    {
        $this->boot();

        foreach ([
            'minimum_value' => [['minimum_value' => '100000000'], ['minimum_value' => '-1'], ['minimum_value' => '']],
            'exchange_rate' => [
                ['exchange_rate' => '0'],
                ['exchange_rate' => '10000000000'],
                ['exchange_rate' => 'abc'],
            ],
            'rate_markup' => [
                ['rate_mode' => 'auto', 'rate_markup' => '1000'],
                ['rate_mode' => 'auto', 'rate_markup' => '-1'],
            ],
        ] as $field => $cases) {
            foreach ($cases as $input) {
                $result = ( new SaveCurrencyAction() )(PageContext::permissive(
                    $input
                    + [
                        'code' => self::CODE,
                        'minimum_value' => '1',
                        'exchange_rate' => '1',
                        'rate_mode' => 'manual',
                    ],
                ));

                self::assertFalse($result->isOk(), json_encode($input));
                self::assertSame([$field], array_keys($result->operations()[0]['payload']['errors']));
                self::assertNull(Currency::findOne(['code' => self::CODE]));
            }
        }
    }

    public function test_currency_at_the_column_edge_is_stored_as_typed_and_update_refuses_what_save_refuses(): void
    {
        $this->boot();
        $this->signIn('admin.boss');

        $saved = ( new SaveCurrencyAction() )(PageContext::permissive([
            'code' => self::CODE,
            'minimum_value' => '99999999.99',
            'exchange_rate' => '0.00000001',
            'rate_mode' => 'manual',
        ]));
        self::assertTrue($saved->isOk());

        $row = static fn(): array => (array) db()
            ->select('id', 'minimum_value', 'exchange_rate', 'rate_markup')
            ->from('currencies')
            ->where('code', self::CODE)
            ->run()
            ->fetch();
        $stored = $row();
        self::assertSame('99999999.99', (string) $stored['minimum_value']);
        self::assertSame('0.00000001', (string) $stored['exchange_rate']);

        foreach ([
            'minimum_value' => ['minimum_value' => '100000000'],
            'exchange_rate' => ['exchange_rate' => '10000000000'],
            'rate_markup' => ['rate_mode' => 'auto', 'rate_markup' => '999.995'],
        ] as $field => $input) {
            $result = ( new UpdateCurrencyAction() )(PageContext::permissive(
                $input
                + [
                    'id' => $stored['id'],
                    'code' => self::CODE,
                    'minimum_value' => '5',
                    'exchange_rate' => '2',
                    'rate_mode' => 'manual',
                ],
            ));

            self::assertFalse($result->isOk(), $field);
            self::assertSame([$field], array_keys($result->operations()[0]['payload']['errors']));
            self::assertSame($stored, $row(), 'a refused update changes nothing');
        }

        $this->quotes([self::CODE => 0.0001]);
        $updated = ( new UpdateCurrencyAction() )(PageContext::permissive([
            'id' => $stored['id'],
            'code' => self::CODE,
            'minimum_value' => '5',
            'rate_mode' => 'auto',
            'rate_markup' => '999.99',
        ]));
        self::assertTrue($updated->isOk());
        self::assertSame('5.00', (string) $row()['minimum_value']);
        self::assertSame('999.99', (string) $row()['rate_markup']);
    }

    public function test_promo_form_refuses_numbers_outside_the_columns(): void
    {
        $this->boot();

        foreach ([
            'minimum_amount' => [['minimum_amount' => '100000000'], ['minimum_amount' => '-1']],
            'value' => [
                ['value' => '100000000'],
                ['value' => '-1'],
                ['type' => 'percentage', 'value' => '100.01'],
            ],
        ] as $field => $cases) {
            foreach ($cases as $input) {
                $errors = ( new PromoSaver() )->save(
                    new PromoCode(),
                    $input
                    + [
                        'code' => self::PROMO,
                        'type' => 'amount',
                        'value' => '10',
                    ],
                );

                self::assertSame([$field], array_keys($errors), json_encode($input));
                self::assertNull(PromoCode::findOne(['code' => self::PROMO]));
            }
        }

        self::assertSame([], ( new PromoSaver() )->save(new PromoCode(), [
            'code' => self::PROMO,
            'type' => 'percentage',
            'value' => '100',
            'minimum_amount' => '99999999.99',
        ]));
        $saved = PromoCode::findOne(['code' => self::PROMO]);
        self::assertInstanceOf(PromoCode::class, $saved);
        self::assertSame(99_999_999.99, $saved->minimum_amount);
    }

    public function test_a_market_rate_currency_is_not_saved_without_a_real_rate(): void
    {
        $this->boot();
        $this->signIn('admin.boss');
        $this->quotes(null);

        $refused = ( new SaveCurrencyAction() )(PageContext::permissive([
            'code' => self::CODE,
            'minimum_value' => '1',
            'rate_mode' => 'auto',
        ]));
        self::assertFalse($refused->isOk());
        self::assertSame(['rate_mode'], array_keys($refused->operations()[0]['payload']['errors']));
        self::assertNull(Currency::findOne(['code' => self::CODE]), 'no currency at the placeholder rate');

        self::assertTrue(
            ( new SaveCurrencyAction() )(PageContext::permissive([
                'code' => self::CODE,
                'minimum_value' => '1',
                'exchange_rate' => '3',
                'rate_mode' => 'manual',
            ]))->isOk(),
        );
        $id = (int) db()->select('id')->from('currencies')->where('code', self::CODE)->run()->fetchColumn();

        $switched = ( new UpdateCurrencyAction() )(PageContext::permissive([
            'id' => $id,
            'code' => self::CODE,
            'minimum_value' => '1',
            'rate_mode' => 'auto',
        ]));
        self::assertFalse($switched->isOk());
        self::assertSame(
            0,
            (int) db()->select('auto_rate')->from('currencies')->where('id', $id)->run()->fetchColumn(),
        );
    }

    public function test_a_new_anchor_whose_rates_cannot_be_fetched_is_not_reported_as_followed(): void
    {
        $this->boot();
        $this->signIn('admin.boss');
        $this->quotes(null);
        db()
            ->insert('currencies')
            ->values([
                'code' => 'XTU',
                'minimum_value' => 1,
                'exchange_rate' => 2,
                'auto_rate' => true,
                'rate_markup' => 0,
            ])
            ->run();

        $saved = ( new SaveCurrencyAction() )(PageContext::permissive([
            'code' => self::CODE,
            'minimum_value' => '1',
            'exchange_rate' => '0.00000001',
            'rate_mode' => 'manual',
        ]));

        self::assertTrue($saved->isOk());
        $toasts = array_column(array_column($saved->operations(), 'payload'), 'message');
        self::assertContains(__('admin-currency.messages.anchor_changed', [':code' => self::CODE]), $toasts);
        self::assertContains(__('admin-currency.messages.rates_fetch_error'), $toasts);
    }

    public function test_quotes_that_lack_one_code_are_not_reported_as_a_failed_fetch(): void
    {
        $this->boot();
        $this->signIn('admin.boss');
        $this->quotes(['EUR' => 0.9]);
        db()
            ->insert('currencies')
            ->values([
                'code' => 'XTU',
                'minimum_value' => 1,
                'exchange_rate' => 2,
                'auto_rate' => true,
                'rate_markup' => 0,
            ])
            ->run();

        $saved = ( new SaveCurrencyAction() )(PageContext::permissive([
            'code' => self::CODE,
            'minimum_value' => '1',
            'exchange_rate' => '0.00000001',
            'rate_mode' => 'manual',
        ]));

        $toasts = array_column(array_column($saved->operations(), 'payload'), 'message');
        self::assertContains(__('admin-currency.messages.anchor_changed', [':code' => self::CODE]), $toasts);
        self::assertNotContains(__('admin-currency.messages.rates_fetch_error'), $toasts);
    }

    public function test_a_currency_written_over_the_api_is_checked_as_the_form_checks_it(): void
    {
        $this->boot();
        $resource = new CurrencyResource();
        $refused = static function (array $payload, ?Currency $currency = null) use ($resource): array {
            try {
                $resource->hydrate($currency ?? new Currency(), $payload);
            } catch (ApiException $e) {
                return array_keys($e->details['errors']);
            }

            return [];
        };

        $this->quotes(null);
        self::assertSame(['code'], $refused(['code' => 'XYZ1', 'exchange_rate' => 1]));
        self::assertSame(['auto_rate'], $refused(['code' => self::CODE, 'exchange_rate' => 1, 'auto_rate' => true]));
        self::assertSame(['exchange_rate'], $refused(['code' => self::CODE, 'exchange_rate' => 0]));

        $this->quotes([self::CODE => 4.0]);
        $currency = new Currency();
        $resource->hydrate($currency, ['code' => strtolower(self::CODE), 'exchange_rate' => 1, 'auto_rate' => true]);
        self::assertSame(self::CODE, $currency->code);
        self::assertSame(app(CurrencyRateService::class)->rateFor(self::CODE, 0.0), $currency->exchange_rate);
        self::assertNotSame(1.0, $currency->exchange_rate, 'the rate comes from the quotes, not the payload');
        $currency->save();
        self::assertSame(['exchange_rate'], $refused(['exchange_rate' => 1], $currency));
    }

    /** @param ?array<string, float> $rates what the rates API answers */
    private function quotes(?array $rates): void
    {
        app()->getContainer()->set(CurrencyRateService::class, new class($rates) extends CurrencyRateService {
            /** @param ?array<string, float> $rates */
            public function __construct(
                private readonly ?array $rates,
            ) {
            }

            public function fetchRates(string $baseCurrency): ?array
            {
                return $this->rates;
            }
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $row) {
            if ($row instanceof User) {
                db()->delete('audit_logs', ['actor_id' => $row->id])->run();
            }
        }
        db()->delete('currencies', ['code' => self::CODE])->run();
        db()->delete('currencies', ['code' => 'XTU'])->run();
        db()->delete('promo_codes', ['code' => self::PROMO])->run();
        foreach (array_reverse($this->created) as $row) {
            $row->delete();
        }
        db()->delete('users')->where('email', 'LIKE', 'phpunit_money_range_%')->run();

        parent::tearDown();
    }

    private function boot(): void
    {
        $this->bootApp('/admin/currency')->get(DatabaseConnection::class)->getOrm();
    }

    private function signIn(string $permissionName): void
    {
        $permission = Permission::query()->where(['name' => $permissionName])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_money_range_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Money Range Admin';
        $user->email = 'phpunit_money_range_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();
        array_push($this->created, $role, $user);

        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }
}
