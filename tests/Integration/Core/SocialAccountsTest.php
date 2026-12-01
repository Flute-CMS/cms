<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\PageContext;
use Flute\Core\App;
use Flute\Core\Auth\SocialAccounts;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Events\UserTwoFactorChangedEvent;
use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
use Flute\Core\Services\TwoFactorService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SocialAccountsTest extends IntegrationTestCase
{
    use ModerationHarness;

    /** @var list<SocialNetwork> */
    private array $networks = [];

    public function test_accounts_are_found_by_external_id_within_one_network_and_never_leak_tokens(): void
    {
        $app = $this->boot();
        $accounts = $app->get(SocialAccounts::class);
        $discord = $this->network('PhpunitDiscord');
        $steam = $this->network('PhpunitSteam');
        $alice = $this->account(0);
        $bob = $this->account(0);
        $nobody = $this->account(0);
        $this->link($alice, $discord, '1001', ['access_token' => 'SECRET-TOKEN']);
        $this->link($bob, $discord, '1002');
        $this->link($bob, $steam, '1001');

        self::assertSame($alice->id, $accounts->userBy('PhpunitDiscord', '1001')?->id);
        self::assertSame($bob->id, $accounts->userBy('PhpunitSteam', '1001')?->id, 'the same id on another network');
        self::assertNull($accounts->userBy('PhpunitDiscord', '9999'));
        self::assertNull($accounts->userBy('PhpunitUnknown', '1001'));
        self::assertNull($accounts->userBy('PhpunitDiscord', ''));

        self::assertSame('1001', $accounts->externalId($alice, 'PhpunitDiscord'));
        self::assertNull($accounts->externalId($alice, 'PhpunitSteam'));
        self::assertSame(
            [$alice->id => '1001', $bob->id => '1002'],
            $accounts->externalIds([$alice->id, $bob->id, $nobody->id, $alice->id], 'PhpunitDiscord'),
        );
        self::assertSame([], $accounts->externalIds([], 'PhpunitDiscord'));
        self::assertStringNotContainsString(
            'SECRET-TOKEN',
            json_encode($accounts->externalIds([$alice->id], 'PhpunitDiscord')),
        );
    }

    public function test_a_temporary_account_is_not_an_account(): void
    {
        $app = $this->boot();
        $network = $this->network('PhpunitDiscord');
        $ghost = $this->account(0);
        $ghost->isTemporary = true;
        $ghost->save();
        $this->link($ghost, $network, '2001');

        self::assertNull($app->get(SocialAccounts::class)->userBy('PhpunitDiscord', '2001'));
    }

    public function test_switching_the_second_factor_is_announced_once_after_it_is_stored(): void
    {
        $app = $this->boot();
        $user = $this->account(0);
        $service = $app->get(TwoFactorService::class);
        $heard = [];
        events()->addListener(UserTwoFactorChangedEvent::NAME, static function (UserTwoFactorChangedEvent $e) use (
            &$heard,
        ): void {
            $stored = User::findByPK($e->user->id);
            $heard[] = [$e->user->id, $e->enabled, $stored->two_factor_confirmed_at !== null];
        });

        $service->enableForUser($user, 'JBSWY3DPEHPK3PXP', ['code-one', 'code-two']);
        $service->disableForUser($user);

        self::assertSame([[$user->id, true, true], [$user->id, false, false]], $heard);
    }

    public function test_a_generated_secret_is_stored_whole(): void
    {
        $app = $this->boot();
        $user = $this->account(0);
        $service = $app->get(TwoFactorService::class);
        $secret = $service->generateSecretKey();

        // An encrypted secret is 256 characters: longer than a varchar(255) column holds.
        $service->enableForUser($user, $secret, $service->generateRecoveryCodes());

        $stored = User::findByPK($user->id);
        self::assertTrue($stored->hasTwoFactorEnabled());
        self::assertTrue($service->verifyCode($stored, $service->createTOTP($stored, $secret)->now()));
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                foreach ($this->networks as $network) {
                    db()->delete('user_social_networks')->where('socialNetwork_id', $network->id)->run();
                    db()->delete('social_networks')->where('id', $network->id)->run();
                }
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_hiding_a_linked_account_announces_that_the_user_changed(): void
    {
        $this->boot();
        $network = $this->network('PhpunitSteam');
        $user = $this->account(0);
        $this->link($user, $network, '1001');
        $user->socialNetworks = [UserSocialNetwork::findOne(['value' => '1001', 'socialNetwork_id' => $network->id])];
        $this->actAs($user);

        $heard = [];
        events()->addListener(UserChangedEvent::NAME, static function (UserChangedEvent $event) use (&$heard): void {
            $heard[] = $event->getUser()->id;
        });

        ( new ProfileEditSurface() )->changeVisibility(PageContext::permissive(['socialKey' => 'PhpunitSteam']));

        self::assertSame([$user->id], $heard, 'a module that cached who is visible has nothing to react to otherwise');
        self::assertSame(
            1,
            (int) db()
                ->select('hidden')
                ->from('user_social_networks')
                ->where('value', '1001')
                ->where('socialNetwork_id', $network->id)
                ->run()
                ->fetchColumn(),
        );
    }

    private function boot(): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }

    private function network(string $key): SocialNetwork
    {
        $network = new SocialNetwork();
        $network->key = $key;
        $network->settings = [];
        $network->icon = '';
        $network->enabled = false;
        $network->allowToRegister = false;
        $network->save();

        return $this->networks[] = $network;
    }

    /** @param array<string, string> $additional */
    private function link(User $user, SocialNetwork $network, string $value, array $additional = []): void
    {
        $link = new UserSocialNetwork();
        $link->user = $user;
        $link->socialNetwork = $network;
        $link->value = $value;
        $link->setAdditional($additional);
        $link->save();
    }
}
