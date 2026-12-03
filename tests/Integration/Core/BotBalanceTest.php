<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Render\TelegramRenderer;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Bots\BalanceCommand;
use Flute\Core\Modules\Payments\Contracts\WalletBalance;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BotBalanceTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected function tearDown(): void
    {
        try {
            $this->dropCreated();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }
        parent::tearDown();
    }

    public function test_the_site_balance_and_every_wallet_line_are_shown_to_the_caller_only(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
        config()->set('app.balance_enabled', true);
        config()->set('lk.currency_view', 'RUB');
        $user = $this->account(0);
        $user->balance = 1250.5;
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::WALLET_BALANCE, new class implements WalletBalance {
            public function balance(User $user): ?array
            {
                return ['label' => 'Coins', 'value' => '40'];
            }
        });
        $registry->add(SurfaceKeys::WALLET_BALANCE, new class implements WalletBalance {
            public function balance(User $user): ?array
            {
                return null;
            }
        });

        $reply = ( new BalanceCommand($registry) )->handle(new BotRequest(BotRequest::TELEGRAM, $user, '1', 'balance'));

        self::assertTrue($reply->private);
        self::assertSame(
            [__('def.balance') => '1 250.5 RUB', 'Coins' => '40'],
            array_column($reply->facts, 'value', 'label'),
        );
        self::assertNotEmpty(TelegramRenderer::rich($reply, 'balance')['blocks']);
        self::assertNotSame('', TelegramRenderer::plain($reply, 'balance')['text']);
        self::assertNotEmpty(DiscordRenderer::message($reply, 'balance'));

        config()->set('app.balance_enabled', false);
        $none = ( new BalanceCommand(new SurfaceRegistry()) )->handle(
            new BotRequest(BotRequest::DISCORD, $user, '1', 'balance'),
        );
        self::assertSame([__('bots.balance.none')], $none->text);
        self::assertSame([], $none->buttons);
    }
}
