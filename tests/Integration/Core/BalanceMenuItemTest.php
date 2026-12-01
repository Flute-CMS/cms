<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Surfaces\BalanceMenuItem;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The balance in the account menu: shown with the amount where the site takes top-ups, absent otherwise. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BalanceMenuItemTest extends IntegrationTestCase
{
    public function test_the_menu_tells_the_balance_and_leads_to_top_up_only_where_top_up_is_taken(): void
    {
        $this->bootApp('/');
        $config = app(ConfigurationService::class);
        $config->set('app.balance_enabled', true);
        $config->set('lk.currency_view', 'RUB');
        $user = new User();
        $user->id = 7;
        $user->balance = 1250.4;

        cache()->set('flute.payment_gateways', [(object) ['enabled' => true]], 60);
        $item = ( new BalanceMenuItem() )->provide($user);
        self::assertNotNull($item);
        self::assertSame(route('lk'), $item->url);
        self::assertSame("1 250.4\u{00A0}RUB", $item->counter, 'kopecks are shown, never rounded up');
        $user->balance = 99.6;
        self::assertSame("99.6\u{00A0}RUB", ( new BalanceMenuItem() )->provide($user)?->counter);
        $user->balance = 100;
        self::assertSame("100\u{00A0}RUB", ( new BalanceMenuItem() )->provide($user)?->counter);
        self::assertContains(
            'def.balance',
            array_map(static fn($entry): string => $entry->label, app(UserCard::class)->menu($user)),
            'the core registers it for every theme',
        );

        cache()->set('flute.payment_gateways', [(object) ['enabled' => false]], 60);
        self::assertNull(( new BalanceMenuItem() )->provide($user), 'no gateway switched on');

        cache()->set('flute.payment_gateways', [(object) ['enabled' => true]], 60);
        $config->set('app.balance_enabled', false);
        self::assertNull(( new BalanceMenuItem() )->provide($user), 'balance switched off');
    }
}
