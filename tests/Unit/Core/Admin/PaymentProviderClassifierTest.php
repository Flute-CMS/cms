<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Marketplace\Services\ModuleCategoryService;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Tests\Support\FluteTestCase;

/**
 * The payment wizard finds provider modules without knowing any by name:
 * marketplace category / tags / module.json first, then the vocabulary in
 * `config/catalog.php`. Rows below are real catalogue entries (2026-09).
 */
final class PaymentProviderClassifierTest extends FluteTestCase
{
    private const PAYMENT = [
        ['slug' => 'cshost', 'name' => 'CSHost', 'description' => 'Модуль для интеграции кассы CSHOST во Flute.'],
        [
            'slug' => 'examplegateway',
            'name' => 'ExampleGateway',
            'description' => 'Модуль для интеграции ExampleGateway во Flute.',
        ],
        ['slug' => 'monobank', 'name' => 'Monobank', 'description' => 'Модуль для интеграции Monobank во Flute.'],
        ['slug' => 'yoomoney', 'name' => 'Yoomoney', 'description' => 'Модуль для интеграции Yoomoney во Flute'],
        ['slug' => 'paypal', 'name' => 'PayPal', 'description' => "Module for integrating:\n- PayPal REST"],
        ['slug' => 'mercadopago', 'name' => 'Mercadopago', 'description' => 'Integration MercadoPago into Flute'],
        [
            'slug' => 'c',
            'name' => 'CardLink',
            'description' => 'Модуль для интеграции платежной системы CardLink - https://cardlink.link/',
        ],
        ['slug' => 'stripe', 'name' => 'Stripe', 'description' => 'Stripe integration into Flute '],
        ['slug' => 'tbank', 'name' => 'TBankPayment', 'description' => 'Платежный шлюз для работы с кассой Т-Банк'],
        ['slug' => 'heleket', 'name' => 'HeleketPayment', 'description' => 'Интеграция с https://heleket.com/ru'],
        ['slug' => 'platega', 'name' => 'Platega', 'description' => 'Интеграция с платежкой platega.io'],
    ];

    private const OTHER = [
        [
            'slug' => 'acceptcookie',
            'name' => 'AcceptCookie',
            'description' => "Модуль для вывода информации о подтверждении Cookie.\n\nModule for displaying information about the confirmation of Cookie.",
        ],
        [
            'slug' => 'minibalance',
            'name' => 'MiniBalance',
            'description' => 'Модуль для вывода маленького баланса в Navbar сайта (зависит от шаблона).',
        ],
        [
            'slug' => 'store',
            'name' => 'Store',
            'description' => "Модуль магазина. \n\nФункции:\n1. Покупка и подтверждение",
        ],
        [
            'slug' => 'discordwebhooks',
            'name' => 'DiscordWebhooks',
            'description' => "В Discord заводите входящий вебхук на нужный канал.\n\nИз коробки доступны типы вроде: новый пользователь, успешный платёж.",
        ],
        [
            'slug' => 'invites',
            'name' => 'Invites',
            'description' => 'У каждого игрока есть своя реферальная ссылка и короткий код.',
        ],
        ['slug' => 'banners', 'name' => 'Banners', 'description' => 'Модуль для вывода изображений в виде слайдера.'],
    ];

    public function test_payment_modules_are_found_by_vocabulary_not_by_name_list(): void
    {
        $classifier = $this->classifier();

        foreach (self::PAYMENT as $row) {
            self::assertSame('payment', $classifier->getModuleCategory($row), $row['slug']);
        }
        foreach (self::OTHER as $row) {
            self::assertNotSame('payment', $classifier->getModuleCategory($row), $row['slug']);
        }
    }

    public function test_declared_category_and_tags_win_over_words(): void
    {
        $classifier = $this->classifier();

        self::assertSame('payment', $classifier->getModuleCategory(['name' => 'Acme', 'category' => 'Payment']));
        self::assertSame('payment', $classifier->getModuleCategory([
            'name' => 'Acme',
            'tags' => [['name' => 'payment']],
        ]));
        self::assertSame('ui', $classifier->getModuleCategory(['name' => 'Stripe', 'category' => 'ui']));
        self::assertSame('utility', $classifier->getModuleCategory(['name' => 'Acme', 'category' => 'nonsense']));
    }

    public function test_core_holds_no_vocabulary_of_its_own(): void
    {
        self::assertSame('utility', ( new ModuleCategoryService([]) )->getModuleCategory(self::PAYMENT[1]));
    }

    public function test_region_is_read_from_the_description_language(): void
    {
        self::assertSame([PaymentProviders::REGION_CIS], PaymentProviders::regions('Модуль для интеграции кассы'));
        self::assertSame([PaymentProviders::REGION_WORLD], PaymentProviders::regions('Stripe integration into Flute'));
        self::assertSame(
            [PaymentProviders::REGION_CIS, PaymentProviders::REGION_WORLD],
            PaymentProviders::regions("Модуль оплаты.\n\nPayment module."),
        );
    }

    public function test_methods_and_host_come_from_the_description(): void
    {
        self::assertSame(['cards', 'sbp'], PaymentProviders::methods('Оплата картой и через СБП'));
        self::assertSame(['crypto'], PaymentProviders::methods('Accepts USDT and other crypto'));
        // A brand that starts with "Card" is not a card method.
        self::assertSame([], PaymentProviders::methods('Интеграция CardLink'));

        self::assertSame('pally.info', PaymentProviders::host('Платежный шлюз для https://pally.info/ с ссылкой.'));
        self::assertSame('', PaymentProviders::host('Подробнее - https://docs.flute-cms.com/ru/api'));
    }

    public function test_home_region_then_local_then_popular(): void
    {
        $cards = [
            ['key' => 'world', 'regions' => ['world'], 'source' => 'market', 'downloads' => 900],
            ['key' => 'ru-small', 'regions' => ['cis'], 'source' => 'market', 'downloads' => 5],
            ['key' => 'ru-big', 'regions' => ['cis'], 'source' => 'market', 'downloads' => 500],
            ['key' => 'ru-local', 'regions' => ['cis'], 'source' => 'local', 'downloads' => 0],
        ];

        self::assertSame(
            ['ru-local', 'ru-big', 'ru-small', 'world'],
            array_column(PaymentProviders::sortByRegion($cards, 'cis'), 'key'),
        );
        self::assertSame('world', PaymentProviders::sortByRegion($cards, 'world')[0]['key']);
    }

    private function classifier(): ModuleCategoryService
    {
        $config = require self::projectPath('config/catalog.php');

        return new ModuleCategoryService($config['categories']);
    }
}
