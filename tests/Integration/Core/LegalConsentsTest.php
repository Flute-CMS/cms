<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Http\Controllers\AuthApiController;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Legal\Consents;
use Flute\Core\Legal\CookieConsent;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Auth\Events\RegisterFormRenderingEvent;
use Flute\Core\Modules\Auth\Events\UserLoggedInEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Modules\Auth\Wire\RegisterSurface;
use Flute\Core\Players\PlayerService;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegalConsentsTest extends IntegrationTestCase
{
    use ModerationHarness;

    /** @var list<string> logins registered through the surface */
    private array $registered = [];

    public function test_a_site_that_never_wrote_its_documents_asks_for_nothing(): void
    {
        $app = $this->boot();
        $consents = $app->get(Consents::class);
        $user = $this->account(0);

        self::assertTrue((bool) config('legal.consent.required'), 'the shipped default is on');
        self::assertSame([], $consents->required());
        self::assertSame([], $consents->missing($user));
        $this->passesTheGate($app, $user);
        self::assertSame('', $this->registerSlot());
    }

    public function test_only_documents_the_site_published_are_required_and_the_switch_turns_it_off(): void
    {
        $app = $this->boot();
        $consents = $app->get(Consents::class);

        $this->publish('terms');
        self::assertSame(['terms'], $consents->required(), 'privacy is still the shipped template');

        app(ConfigurationService::class)->set('auth.privacy_url', 'https://example.test/privacy');
        self::assertSame(['terms', 'privacy'], $consents->required());

        app(ConfigurationService::class)->set('legal.consent.documents', ['privacy', 'offer', 'nonsense', 'privacy']);
        self::assertSame(['privacy'], $consents->required(), 'an unpublished or unknown document is never asked for');

        app(ConfigurationService::class)->set('legal.consent.required', false);
        self::assertSame([], $consents->required());
        self::assertSame([], $consents->missing($this->account(0)));
    }

    public function test_login_is_refused_until_the_documents_are_accepted_and_the_second_factor_goes_first(): void
    {
        $app = $this->boot();
        $consents = $app->get(Consents::class);
        $auth = $app->get(AuthenticationService::class);
        $user = $this->account(0);
        $this->publish('terms');

        self::assertSame(['terms'], $consents->missing($user));
        try {
            $auth->authenticateByUserId($user->id);
            self::fail('a session opened without consent');
        } catch (ConsentRequiredException $refused) {
            self::assertSame($user->id, $refused->getUser()->id);
            self::assertSame(['terms'], $refused->getDocuments());
        }
        self::assertFalse(user()->isLoggedIn());

        $protected = $this->account(0);
        $protected->two_factor_secret = 'SECRET';
        $protected->two_factor_confirmed_at = new DateTimeImmutable();
        $protected->save();
        app(ConfigurationService::class)->set('auth.two_factor.enabled', true);
        try {
            $auth->authenticateByUserId($protected->id);
            self::fail('a session opened without the second factor');
        } catch (TwoFactorRequiredException) {
            self::assertFalse(user()->isLoggedIn(), 'consent is asked only once the second factor is settled');
        }

        $consents->record($user, ['terms', 'nonsense'], 'login', '203.0.113.7');
        self::assertSame([], $consents->missing($user));
        $this->passesTheGate($app, $user);

        $rows = $consents->history($user);
        self::assertCount(1, $rows);
        self::assertSame(['terms', 'login', $consents->version('terms')], [
            $rows[0]->document,
            $rows[0]->source,
            $rows[0]->version,
        ]);
        self::assertSame(64, strlen((string) $rows[0]->ipHash));
        self::assertStringNotContainsString('203.0.113.7', (string) $rows[0]->ipHash);

        $consents->record($user, ['terms'], 'made-up source');
        self::assertCount(1, $consents->history($user), 'an unknown source is not journaled');
        self::assertSame(['terms'], $consents->missing($this->account(0)), 'one user\'s consent is not another\'s');
    }

    public function test_a_new_edition_asks_again_only_when_the_site_wants_it(): void
    {
        $app = $this->boot();
        $consents = $app->get(Consents::class);
        $user = $this->account(0);
        $this->publish('terms');
        $consents->record($user, ['terms'], 'register');

        $this->publish('terms', 'Second edition');
        self::assertSame([], $consents->missing($user), 'reconfirm is off by default');

        app(ConfigurationService::class)->set('legal.consent.reconfirm', true);
        self::assertSame(['terms'], $consents->missing($user));
        try {
            $app->get(AuthenticationService::class)->authenticateByUserId($user->id);
            self::fail('a session opened on the old edition');
        } catch (ConsentRequiredException) {
            self::assertFalse(user()->isLoggedIn());
        }

        $consents->record($user, ['terms'], 'login');
        self::assertSame([], $consents->missing($user));
        self::assertSame(
            ['login', 'register'],
            array_map(static fn($row): string => $row->source, $consents->history($user)),
            'the journal only grows',
        );
    }

    public function test_sign_up_needs_the_tick_and_journals_it_with_the_account(): void
    {
        $app = $this->boot();
        $this->publish('terms');
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $login = 'phpunit_' . bin2hex(random_bytes(4));
        $this->registered[] = $login;
        $form = [
            'name' => 'Consent Tester',
            'login' => $login,
            'email' => $login . '@example.test',
            'password' => 'Str0ng-pass-phrase',
            'password_confirmation' => 'Str0ng-pass-phrase',
        ];

        self::assertStringContainsString('name="legal_consent"', $this->registerSlot());

        $refused = $this->register($app, $form);
        self::assertFalse($refused?->isOk());
        self::assertNull(User::query()->where('login', $login)->fetchOne(), 'no account without the tick');

        $done = $this->register($app, $form + ['legal_consent' => '1']);
        self::assertTrue($done?->isOk());
        $user = User::query()->where('login', $login)->fetchOne();
        self::assertInstanceOf(User::class, $user);
        $rows = $app->get(Consents::class)->history($user);
        self::assertSame(
            [['terms', 'register']],
            array_map(static fn($row): array => [
                $row->document,
                $row->source,
            ], $rows),
        );
        self::assertSame([], $app->get(Consents::class)->missing($user));
    }

    public function test_a_visitors_cookie_choice_is_journaled_without_identity(): void
    {
        $app = $this->boot();
        $visitor = bin2hex(random_bytes(16));
        $rows = static fn(): array => db()
            ->select()
            ->from('cookie_consents')
            ->where('visitor_hash', hash('sha256', $visitor))
            ->fetchAll();

        $response = $this->send($app, '/legal/cookie-consent', ['choice' => 'necessary', 'visitor' => $visitor]);
        self::assertSame(204, $response->getStatusCode());
        self::assertSame([], $response->headers->getCookies(), 'the page stays cacheable: no cookie comes back');

        $this->send($app, '/legal/cookie-consent', ['choice' => 'all', 'visitor' => $visitor]);
        $stored = $rows();
        self::assertCount(2, $stored, 'every choice is a new row');
        self::assertSame(
            [['necessary'], ['necessary', 'analytics', 'marketing']],
            array_map(static fn(array $row): array => json_decode((string) $row['categories'], true), $stored),
        );
        self::assertStringNotContainsString($visitor, json_encode($stored));

        self::assertTrue(CookieConsent::log('all', $visitor));
        self::assertCount(2, $rows(), 'the same choice again is not a new row');

        $forged = FluteRequest::create('/legal/cookie-consent', 'POST', [
            'choice' => 'necessary',
            'visitor' => $visitor,
        ]);
        $forged->headers->set('X-Requested-With', 'XMLHttpRequest');
        $forged->setSession(new Session(new MockArraySessionStorage()));
        $app->bind(FluteRequest::class, $forged);
        self::assertGreaterThanOrEqual(400, $app->get(RouterInterface::class)->dispatch($forged)->getStatusCode());
        self::assertCount(2, $rows(), 'a request without the page\'s token is not journaled');

        foreach ([
            ['choice' => 'everything', 'visitor' => $visitor],
            ['choice' => 'all', 'visitor' => 'not-an-id'],
            ['choice' => 'all'],
        ] as $bad) {
            self::assertSame(204, $this->send($app, '/legal/cookie-consent', $bad)->getStatusCode());
        }
        self::assertCount(2, $rows());

        app(ConfigurationService::class)->set('legal.cookie_consent.enabled', false);
        $this->send($app, '/legal/cookie-consent', ['choice' => 'all', 'visitor' => $visitor]);
        self::assertCount(2, $rows(), 'no banner, no journal');

        db()->delete('cookie_consents')->where('visitor_hash', hash('sha256', $visitor))->run();
    }

    public function test_a_parked_login_dies_with_a_new_password_and_never_skips_a_new_second_factor(): void
    {
        $app = $this->boot();
        $this->publish('terms');
        app(ConfigurationService::class)->set('auth.two_factor.enabled', false);
        $flow = $app->get(LoginFlow::class);

        [$user, $login] = $this->withPassword();
        $flow->login(PageContext::permissive(['loginOrEmail' => $login, 'password' => 'Str0ng-pass-phrase']));
        self::assertTrue($flow->isConsentPending());
        $fresh = User::findByPK($user->id);
        $fresh->setPassword('Another-Str0ng-phrase');
        $fresh->save();

        $flow->acceptConsent(PageContext::permissive(['legal_consent' => '1']));
        self::assertFalse(user()->isLoggedIn(), 'the password the login was made with is gone');
        self::assertNull(session()->get('user_id'));
        self::assertFalse($flow->isConsentPending());
        self::assertSame([], $app->get(Consents::class)->history($user), 'nobody consents in the owner\'s name');

        [$user, $login] = $this->withPassword();
        $flow->login(PageContext::permissive(['loginOrEmail' => $login, 'password' => 'Str0ng-pass-phrase']));
        self::assertTrue($flow->isConsentPending());
        $fresh = User::findByPK($user->id);
        $fresh->two_factor_secret = 'SECRET';
        $fresh->two_factor_confirmed_at = new DateTimeImmutable();
        $fresh->save();
        app(ConfigurationService::class)->set('auth.two_factor.enabled', true);

        $flow->acceptConsent(PageContext::permissive(['legal_consent' => '1']));
        self::assertFalse(user()->isLoggedIn(), 'the tick is not a second factor');
        self::assertNull(session()->get('user_id'));
        self::assertSame([], $app->get(Consents::class)->history($user));

        app(ConfigurationService::class)->set('auth.two_factor.enabled', false);
        [$user, $login] = $this->withPassword();
        $flow->login(PageContext::permissive(['loginOrEmail' => $login, 'password' => 'Str0ng-pass-phrase']));
        $flow->acceptConsent(PageContext::permissive(['legal_consent' => '1']));
        self::assertSame($user->id, session()->get('user_id'), 'an untouched account still finishes its login');
    }

    public function test_a_remember_cookie_opens_no_session_until_the_documents_are_accepted(): void
    {
        $app = $this->boot();
        $this->publish('terms');
        app(ConfigurationService::class)->set('auth.security_token', false);
        app(ConfigurationService::class)->set('auth.check_ip', false);
        $user = $this->account(0);
        $device = new UserDevice();
        $device->user = $user;
        $device->deviceDetails = 'phpunit-device';
        $device->ip = '127.0.0.42';
        $device->save();
        $plain = 'phpunit_consent_' . bin2hex(random_bytes(8));
        $token = new RememberToken();
        $token->user = $user;
        $token->userDevice = $device;
        $token->token = hash('sha256', $plain);
        $token->lastUsedAt = new DateTimeImmutable();
        $token->save();

        $byCookie = static function () use ($plain): void {
            session()->clear();
            user()->clearCurrentUser();
            $cookie = new ReflectionProperty(user(), 'userToken');
            $cookie->setAccessible(true);
            $cookie->setValue(user(), $plain);
            user()->authSession(true);
        };

        $byCookie();
        self::assertNull(session()->get('user_id'), 'the cookie alone must not skip the consent step');
        self::assertNull(user()->getCurrentUser());

        $app->get(Consents::class)->record($user, ['terms'], 'login');
        $queries = $this->queriesOf($byCookie);
        self::assertSame($user->id, session()->get('user_id'));
        self::assertCount(
            1,
            array_filter($queries, static fn(string $sql): bool => str_contains($sql, 'user_consents')),
            'the check costs one read',
        );

        app(ConfigurationService::class)->set('legal.consent.required', false);
        $queries = $this->queriesOf($byCookie);
        self::assertSame($user->id, session()->get('user_id'));
        self::assertSame(
            [],
            array_filter($queries, static fn(string $sql): bool => str_contains($sql, 'user_consents')),
            'and nothing while consent is off',
        );
    }

    public function test_api_sign_up_needs_the_consent_field_and_journals_it(): void
    {
        $app = $this->boot();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $payload = function (): array {
            $login = 'phpunit_' . bin2hex(random_bytes(4));
            $this->registered[] = $login;

            return [
                'name' => 'Consent Tester',
                'login' => $login,
                'email' => $login . '@example.test',
                'password' => 'Str0ng-pass-phrase',
            ];
        };

        $free = $payload();
        $response = $this->api($app, '/api/v1/auth/register', $free);
        self::assertSame(201, $response->getStatusCode(), 'nothing is asked while no document is required');
        self::assertSame([], $this->describedConsent($app));

        $this->publish('terms');
        self::assertSame(['terms'], $this->describedConsent($app));
        $asked = $payload();
        foreach ([[], ['legal_consent' => false], ['legal_consent' => 'no']] as $without) {
            $response = $this->api($app, '/api/v1/auth/register', $asked + $without);
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(
                'validation_failed',
                json_decode((string) $response->getContent(), true)['errors'][0]['code'],
            );
        }
        self::assertNull(User::query()->where('login', $asked['login'])->fetchOne(), 'no account without the field');

        $response = $this->api($app, '/api/v1/auth/register', $asked + ['legal_consent' => true]);
        self::assertSame(201, $response->getStatusCode());
        $user = User::query()->where('login', $asked['login'])->fetchOne();
        self::assertInstanceOf(User::class, $user);
        self::assertSame(
            [['terms', 'register']],
            array_map(static fn($row): array => [
                $row->document,
                $row->source,
            ], $app->get(Consents::class)->history($user)),
        );
        self::assertNull(session()->get('user_id'), 'the API still opens no web session');
    }

    public function test_sign_up_journals_the_consent_before_any_session_exists(): void
    {
        $app = $this->boot();
        $this->publish('terms');
        app(ConfigurationService::class)->set('auth.registration.confirm_email', false);
        $login = 'phpunit_' . bin2hex(random_bytes(4));
        $this->registered[] = $login;
        $seen = [];
        events()->addListener(UserLoggedInEvent::NAME, static function (UserLoggedInEvent $event) use (
            &$seen,
            $app,
        ): void {
            $seen[] = $app->get(Consents::class)->missing($event->getUser());
        });
        events()->addListener(UserRegisteredEvent::NAME, static function () use (&$seen): void {
            $seen[] = session()->get('user_id');
        });

        $done = $this->register($app, [
            'name' => 'Consent Tester',
            'login' => $login,
            'email' => $login . '@example.test',
            'password' => 'Str0ng-pass-phrase',
            'password_confirmation' => 'Str0ng-pass-phrase',
            'legal_consent' => '1',
        ]);

        self::assertTrue($done?->isOk());
        self::assertSame([null, []], $seen, 'account first, then the journal, then the gated login');
        $user = User::query()->where('login', $login)->fetchOne();
        self::assertSame($user->id, session()->get('user_id'));
        self::assertNotNull(session()->get('pwd_fp'), 'the session is opened by the login path, not by hand');
    }

    public function test_an_edit_in_any_language_asks_everyone_and_old_rows_stay_valid(): void
    {
        $app = $this->boot();
        $consents = $app->get(Consents::class);
        $config = app(ConfigurationService::class);
        $this->publish('terms');
        $config->set('legal.i18n.documents.terms.content', ['de' => 'Erste Fassung']);
        $config->set('legal.consent.reconfirm', true);
        $default = LocaleText::defaultLocale();

        $old = $this->account(0);
        db()
            ->insert('user_consents')
            ->values([
                'user_id' => $old->id,
                'document' => 'terms',
                'version' => hash('sha256', 'First edition'),
                'locale' => $default,
                'source' => 'register',
                'accepted_at' => new DateTimeImmutable(),
            ])
            ->run();
        self::assertSame([], $consents->missing($old), 'a row journaled the old way is still an acceptance');

        $new = $this->account(0);
        $consents->record($new, ['terms'], 'register');
        self::assertSame($consents->version('terms'), $consents->history($new)[0]->version);
        self::assertSame([], $consents->missing($new));

        $config->set('legal.i18n.documents.terms.content', ['de' => 'Zweite Fassung']);
        self::assertSame(['terms'], $consents->missing($new), 'whatever language they read it in');

        $this->publish('terms', 'Second edition');
        self::assertSame(['terms'], $consents->missing($old));
    }

    public function test_a_confirmed_address_parks_the_consent_step_instead_of_a_dead_end(): void
    {
        $app = $this->boot();
        $this->publish('terms');
        $user = $this->account(0);
        $user->verified = false;
        $user->save();
        app(ConfigurationService::class)->set('auth.registration.confirm_email', true);
        $token = auth()->createVerificationToken($user)->rawToken;

        self::assertTrue(auth()->verify($token));

        self::assertNull(session()->get('user_id'));
        self::assertTrue($app->get(LoginFlow::class)->isConsentPending(), 'the login page has a step to show');
        db()->delete('verification_tokens')->where('user_id', $user->id)->run();
    }

    public function test_the_address_hash_is_keyed(): void
    {
        $this->boot();

        self::assertSame(
            hash_hmac('sha256', '203.0.113.7', (string) config('app.key')),
            Consents::ipHash('203.0.113.7'),
        );
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                foreach ($this->registered as $login) {
                    $user = User::query()->where('login', $login)->fetchOne();
                    if ($user instanceof User) {
                        $this->created[] = $user;
                        foreach (app(PlayerService::class)->playersOf($user) as $player) {
                            if (isset($player->id)) {
                                db()->delete('player_identities')->where('player_id', $player->id)->run();
                                db()->delete('players')->where('id', $player->id)->run();
                            }
                        }
                        db()
                            ->delete('audit_logs')
                            ->where('entity', 'user')
                            ->where('entity_id', (string) $user->id)
                            ->run();
                        db()->delete('user_devices')->where('user_id', $user->id)->run();
                    }
                }
                foreach ($this->created as $row) {
                    if ($row instanceof User) {
                        db()->delete('user_consents')->where('user_id', $row->id)->run();
                        db()->delete('remember_tokens')->where('user_id', $row->id)->run();
                        db()->delete('user_devices')->where('user_id', $row->id)->run();
                    }
                }
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/login');
        $app->get(DatabaseConnection::class)->getOrm();
        // Login throttles count by address and live in the database: every test gets its own.
        $app->get(FluteRequest::class)->server->set(
            'REMOTE_ADDR',
            '10.'
                . implode('.', [
                    random_int(0, 255),
                    random_int(0, 255),
                    random_int(1, 254),
                ]),
        );
        app(ConfigurationService::class)->set('legal.consent', [
            'required' => true,
            'documents' => ['terms', 'privacy'],
            'reconfirm' => false,
            'cookie_log_days' => 365,
        ]);
        foreach (['terms', 'privacy', 'offer', 'rules'] as $document) {
            app(ConfigurationService::class)->set('legal.documents.' . $document . '.content', '');
        }
        app(ConfigurationService::class)->set('auth.terms_url', '');
        app(ConfigurationService::class)->set('auth.privacy_url', '');

        return $app;
    }

    private function publish(string $document, string $text = 'First edition'): void
    {
        app(ConfigurationService::class)->set('legal.documents.' . $document . '.content', $text);
    }

    private function passesTheGate(App $app, User $user): void
    {
        $gate = new ReflectionMethod(AuthenticationService::class, 'requireConsent');
        $gate->setAccessible(true);
        $gate->invoke($app->get(AuthenticationService::class), $user);
        $this->addToAssertionCount(1);
    }

    /** @param array<string, string> $input */
    private function register(App $app, array $input): ?ActionResult
    {
        $app->bind(FluteRequest::class, FluteRequest::create('/wire', 'POST', $input));
        $context = PageContext::permissive($input);

        return (new RegisterSurface())
            ->actions($context)
            ->get('register')
            ?->run($context, static fn(string $class) => $app->get($class));
    }

    /** @return array{User, string} */
    private function withPassword(): array
    {
        $user = $this->account(0);
        $login = 'phpunit_' . bin2hex(random_bytes(4));
        $user->login = $login;
        $user->setPassword('Str0ng-pass-phrase');
        $user->save();

        return [$user, $login];
    }

    /**
     * The controller itself: the route's limiter counts by address and would carry over between runs.
     *
     * @param array<string, mixed> $payload
     */
    private function api(App $app, string $path, array $payload): Response
    {
        $request = FluteRequest::create($path, 'POST', [], [], [], [], json_encode($payload));
        $app->bind(FluteRequest::class, $request);

        return $app->get(AuthApiController::class)->register($request);
    }

    /** @return list<string> what `GET /api/v1/auth` says a sign-up has to accept */
    private function describedConsent(App $app): array
    {
        $response = $app->get(AuthApiController::class)->index(FluteRequest::create('/api/v1/auth'));

        return json_decode((string) $response->getContent(), true)['data']['consent_documents'] ?? ['(absent)'];
    }

    private function registerSlot(): string
    {
        $event = new RegisterFormRenderingEvent();
        events()->dispatch($event, RegisterFormRenderingEvent::NAME);

        return $event->renderSlot('beforeSubmit');
    }
}
