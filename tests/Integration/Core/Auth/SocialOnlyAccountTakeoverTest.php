<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Hybridauth\User\Profile;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SocialOnlyAccountTakeoverTest extends IntegrationTestCase
{
    /** @var list<User> */
    private array $users = [];

    protected function tearDown(): void
    {
        foreach ($this->users as $user) {
            foreach (UserSocialNetwork::query()->where('user_id', $user->id)->fetchAll() as $row) {
                $row->delete();
            }
            User::findByPK($user->id)?->delete();
        }

        parent::tearDown();
    }

    public function test_a_session_alone_cannot_give_a_social_only_account_an_email_or_password(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $user = $this->socialOnly();
        user()->setCurrentUser($user, announce: false);
        app(ElevationService::class)->clear();
        $surface = app(ProfileEditSurface::class);
        $login = 'hij' . bin2hex(random_bytes(3));

        $account = $surface->saveAccount(PageContext::permissive([
            'login' => $login,
            'email' => $login . '@attacker.test',
        ]));

        self::assertFalse($account->isOk());
        self::assertNull(User::findByPK($user->id)->email);

        app(ElevationService::class)->rememberSocialSignIn($user->id, true);
        app(ElevationService::class)->grantAfterSocialSignIn();
        self::assertTrue(
            $surface
                ->saveAccount(PageContext::permissive(['login' => $login, 'email' => $login . '@owner.test']))
                ->isOk(),
        );

        app(ElevationService::class)->clear();
        $password = $surface->savePassword(PageContext::permissive([
            'new_password' => 'AttackerPass123!',
            'new_password_confirmation' => 'AttackerPass123!',
        ]));

        self::assertFalse($password->isOk());
        self::assertEmpty(User::findByPK($user->id)->password);
    }

    public function test_a_pending_change_is_dropped_only_by_its_own_action(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);
        $user = $this->socialOnly();
        $user->login = 'pend' . bin2hex(random_bytes(3));
        $user->email = $user->login . '@owner.test';
        $user->verified = false;
        $user->pendingEmail = $pending = $user->login . '@new.test';
        $user->save();
        auth()->createVerificationToken($user, $user->pendingEmail);
        user()->setCurrentUser($user, announce: false);
        $tokens = static fn(): int => (int) db()
            ->select()
            ->from('verification_tokens')
            ->where('user_id', $user->id)
            ->count();

        $saved = app(ProfileEditSurface::class)->saveAccount(PageContext::permissive([
            'login' => $user->login . 'x',
            'email' => $user->email,
        ]));

        self::assertTrue($saved->isOk());
        orm()->getHeap()->clean();
        self::assertSame($pending, User::findByPK($user->id)->pendingEmail, 'a renamed login keeps it');
        self::assertSame(1, $tokens(), 'and the mailed link still works');

        user()->setCurrentUser(User::findByPK($user->id), announce: false);
        $surface = app(ProfileEditSurface::class);
        $notice = (string) $surface->renderFragment('profile-pending-email', PageContext::permissive([]));
        self::assertStringContainsString($pending, $notice);
        self::assertStringContainsString('data-wire-action="cancelPendingEmail"', $notice);

        self::assertTrue($surface->cancelPendingEmail(PageContext::permissive([]))->isOk());
        orm()->getHeap()->clean();
        self::assertNull(User::findByPK($user->id)->pendingEmail);
        self::assertSame(0, $tokens());
        user()->setCurrentUser(User::findByPK($user->id), announce: false);
        $notice = (string) $surface->renderFragment('profile-pending-email', PageContext::permissive([]));
        self::assertStringContainsString('data-wire-fragment="profile-pending-email"', $notice);
        self::assertStringNotContainsString('cancelPendingEmail', $notice);
    }

    public function test_a_fresh_social_sign_in_is_the_confirmation_of_a_social_only_account(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('legal.consent.required', false);
        $user = $this->socialOnly();

        app(ElevationService::class)->rememberSocialSignIn($user->id, true);
        auth()->authenticateById($user->id, false, true);

        self::assertTrue(app(ElevationService::class)->isElevated());
    }

    public function test_an_identity_linked_from_a_live_session_never_opens_the_window(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('legal.consent.required', false);
        $network = new SocialNetwork();
        $network->key = 'PhpunitNet' . bin2hex(random_bytes(3));
        $network->settings = [];
        $network->icon = '';
        $network->enabled = true;
        $network->allowToRegister = true;
        $network->cooldownTime = 0;
        $network->save();
        $owner = $this->profile();
        $stranger = $this->profile();

        try {
            $user = $this->socialOnly();
            $link = new UserSocialNetwork();
            $link->value = (string) $owner->identifier;
            $link->user = $user;
            $link->socialNetwork = $network;
            $link->save();
            $social = new ScriptedSocialService($network);
            $social->adapter = $this->createStub(\Hybridauth\Adapter\AdapterInterface::class);
            $signIn = static function (Profile $profile) use ($social, $user, $network): bool {
                user()->clearCurrentUser();
                app(ElevationService::class)->clear();
                $social->profile = $profile;
                self::assertSame($user->id, $social->authenticateWithRegister($network->key)->id);
                auth()->authenticateById($user->id, false, true);

                return app(ElevationService::class)->isElevated();
            };

            self::assertTrue($signIn($owner), 'the identity the account was made with');

            $social->profile = $owner;
            $social->bindSocialNetwork($user, $network->key);
            self::assertTrue($signIn($owner), 'linking the same identity again changes nothing');

            $social->profile = $stranger;
            $social->bindSocialNetwork($user, $network->key);
            self::assertFalse($signIn($stranger), 'another identity put in its place from a live session');

            $social->profile = $stranger;
            $social->bindSocialNetwork($user, $network->key);
            self::assertFalse($signIn($stranger), 'and linking it again does not clear that');
        } finally {
            foreach (UserSocialNetwork::query()->where('socialNetwork_id', $network->id)->fetchAll() as $row) {
                $row->delete();
            }
            $network->delete();
        }
    }

    public function test_a_signed_in_social_only_account_confirms_by_signing_in_again(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('auth.step_up_enabled', true);
        $network = new SocialNetwork();
        $network->key = 'PhpunitNet' . bin2hex(random_bytes(3));
        $network->settings = [];
        $network->icon = '';
        $network->enabled = true;
        $network->allowToRegister = true;
        $network->cooldownTime = 0;
        $network->save();
        $owner = $this->profile();

        try {
            $user = $this->socialOnly();
            $link = new UserSocialNetwork();
            $link->value = (string) $owner->identifier;
            $link->user = $user;
            $link->socialNetwork = $network;
            $link->save();
            user()->setCurrentUser($user, announce: false);
            $elevation = app(ElevationService::class);
            $elevation->clear();
            $social = new ScriptedSocialService($network);
            $social->adapter = $this->createStub(\Hybridauth\Adapter\AdapterInterface::class);
            app()->bind(\Flute\Core\Modules\Auth\Services\SocialService::class, $social);
            $start =
                static fn(): \Symfony\Component\HttpFoundation\Response => app(\Flute\Core\Auth\Controllers\ReauthController::class)->startSocial(
                    FluteRequest::create('/reauth/social/' . $network->key, 'POST', ['next' => '/admin/update']),
                    $network->key,
                );
            $back =
                static fn(): \Symfony\Component\HttpFoundation\Response => app(\Flute\Core\Modules\Auth\Controllers\SocialAuthController::class)->redirectToProvider(
                    FluteRequest::create('/social/' . $network->key),
                    $network->key,
                );

            self::assertSame($network->key, $elevation->socialProvider());

            $route = ( new \ReflectionMethod(
                \Flute\Core\Auth\Controllers\ReauthController::class,
                'startSocial',
            ) )->getAttributes()[0];
            self::assertSame(\Flute\Core\Router\Annotations\Post::class, $route->getName(), 'a link cannot start it');
            self::assertContains('csrf', $route->getArguments()['middleware']);

            $social->profile = $this->profile();
            self::assertStringContainsString('url=' . url('/social/' . $network->key), (string) $start()->getContent());
            $back();
            self::assertFalse($elevation->isElevated(), 'another identity confirms nothing');
            self::assertCount(
                1,
                UserSocialNetwork::query()->where('user_id', $user->id)->fetchAll(),
                'and is not linked',
            );

            $social->profile = $owner;
            $start();
            self::assertStringContainsString('admin\\/update', (string) $back()->getContent());
            self::assertTrue($elevation->isElevated(), 'the identity the account was made with');
            self::assertNull(session()->get(ElevationService::SOCIAL_REAUTH_KEY));
        } finally {
            foreach (UserSocialNetwork::query()->where('socialNetwork_id', $network->id)->fetchAll() as $row) {
                $row->delete();
            }
            $network->delete();
        }
    }

    public function test_an_identity_an_admin_linked_never_opens_the_window(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('legal.consent.required', false);
        $network = new SocialNetwork();
        $network->key = 'PhpunitNet' . bin2hex(random_bytes(3));
        $network->settings = [];
        $network->icon = '';
        $network->enabled = true;
        $network->allowToRegister = true;
        $network->cooldownTime = 0;
        $network->save();
        $identity = $this->profile();

        try {
            $user = $this->socialOnly();
            app(\Flute\Admin\Packages\User\Services\AdminUsersService::class)->addSocialNetwork($user, [
                'socialNetwork' => $network->id,
                'value' => (string) $identity->identifier,
                'url' => null,
                'name' => 'Linked by staff',
            ]);
            $social = new ScriptedSocialService($network);
            $social->adapter = $this->createStub(\Hybridauth\Adapter\AdapterInterface::class);
            $social->profile = $identity;
            user()->clearCurrentUser();
            app(ElevationService::class)->clear();

            self::assertSame($user->id, $social->authenticateWithRegister($network->key)->id);
            auth()->authenticateById($user->id, false, true);

            self::assertFalse(app(ElevationService::class)->isElevated(), 'the owner never proved that identity');
        } finally {
            foreach (UserSocialNetwork::query()->where('socialNetwork_id', $network->id)->fetchAll() as $row) {
                $row->delete();
            }
            $network->delete();
        }
    }

    public function test_on_a_banned_address_a_known_identity_signs_in_and_a_new_one_is_refused(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        app(ConfigurationService::class)->set('installer.finished', true);
        $network = new SocialNetwork();
        $network->key = 'PhpunitNet' . bin2hex(random_bytes(3));
        $network->settings = [];
        $network->icon = '';
        $network->enabled = true;
        $network->allowToRegister = true;
        $network->cooldownTime = 0;
        $network->save();
        $ip = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254);
        app(FluteRequest::class)->server->set('REMOTE_ADDR', $ip);

        try {
            $banned = $this->socialOnly();
            $device = new UserDevice();
            $device->user = $banned;
            $device->deviceDetails = 'PHPUnit';
            $device->ip = $ip;
            $device->save();
            $block = new UserBlock();
            $block->user = $banned;
            $block->blockedBy = $banned;
            $block->reason = 'phpunit-ban';
            $block->save();

            $known = $this->socialOnly();
            $identity = $this->profile();
            $link = new UserSocialNetwork();
            $link->user = $known;
            $link->socialNetwork = $network;
            $link->value = (string) $identity->identifier;
            $link->save();

            $social = new ScriptedSocialService($network);
            $social->adapter = $this->createStub(\Hybridauth\Adapter\AdapterInterface::class);
            user()->clearCurrentUser();

            $social->profile = $identity;
            self::assertSame($known->id, $social->authenticateWithRegister($network->key)->id);

            $social->profile = $this->profile();
            $refused = false;
            try {
                $social->authenticateWithRegister($network->key);
            } catch (AccessDeniedHttpException $e) {
                $refused = str_contains($e->getMessage(), 'phpunit-ban');
            }
            self::assertTrue($refused, 'a new account from a banned address');
            self::assertNull(UserSocialNetwork::query()->where('value', $social->profile->identifier)->fetchOne());
        } finally {
            foreach ($this->users as $user) {
                db()->delete('user_devices', ['user_id' => $user->id])->run();
                db()->delete('user_blocks', ['user_id' => $user->id])->run();
            }
            foreach (UserSocialNetwork::query()->where('socialNetwork_id', $network->id)->fetchAll() as $row) {
                $row->delete();
            }
            $network->delete();
        }
    }

    public function test_social_registration_keeps_only_an_email_the_provider_verified(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $network = new SocialNetwork();
        $network->key = 'PhpunitNet' . bin2hex(random_bytes(3));
        $network->settings = [];
        $network->icon = '';
        $network->enabled = true;
        $network->allowToRegister = true;
        $network->cooldownTime = 0;
        $network->save();

        try {
            $unverified = $this->profile();
            $this->users[] = $created = social()->registerNewUser($unverified, $network);
            self::assertNull($created->email);

            $verified = $this->profile();
            $verified->emailVerified = $verified->email;
            $this->users[] = $created = social()->registerNewUser($verified, $network);
            self::assertSame($verified->email, $created->email);
        } finally {
            foreach (UserSocialNetwork::query()->where('socialNetwork_id', $network->id)->fetchAll() as $row) {
                $row->delete();
            }
            $network->delete();
        }
    }

    private function profile(): Profile
    {
        $profile = new Profile();
        $profile->identifier = 'ext-' . bin2hex(random_bytes(4));
        $profile->displayName = 'Squatter';
        $profile->email = 'squat_' . bin2hex(random_bytes(4)) . '@example.test';

        return $profile;
    }

    private function socialOnly(): User
    {
        $user = new User();
        $user->name = 'PHPUnit social-only';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        return $this->users[] = $user;
    }
}

/** A provider that answers with the profile the test chose, without leaving the server. */
final class ScriptedSocialService extends \Flute\Core\Modules\Auth\Services\SocialService
{
    public Profile $profile;

    public \Hybridauth\Adapter\AdapterInterface $adapter;

    public function __construct(
        private SocialNetwork $network,
    ) {
    }

    public function retrieveSocialNetwork(string $socialNetworkName): array
    {
        return ['entity' => $this->network];
    }

    public function authenticate(string $providerName, bool $bind = false): array
    {
        return [
            'profile' => $this->profile,
            'adapter' => $this->adapter,
            'tokens' => [],
        ];
    }
}
