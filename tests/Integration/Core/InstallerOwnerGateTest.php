<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Installer\Services\OwnerSetup;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\CsrfTokenService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InstallerOwnerGateTest extends IntegrationTestCase
{
    private const PASSWORD = 'owner-pass-123';

    private const OWNER = '127.0.0.1';

    private const STRANGER = '203.0.113.9';

    private ?Session $session = null;

    private ?string $marker = null;

    protected function tearDown(): void
    {
        if ($this->marker !== null) {
            file_put_contents(storage_path('.installed'), $this->marker);
            $this->marker = null;
        }

        parent::tearDown();
    }

    protected static function ownedTables(): array
    {
        return ['remember_tokens', 'user_devices', 'currencies', 'users'];
    }

    public function test_once_the_owner_exists_the_install_is_the_owners_alone(): void
    {
        $app = $this->bootApp('/install');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->forgetPasswordTries();
        $owner = $this->unfinishedInstallWithOwner();
        router()->registerAttributeRoutes(
            [BASE_PATH . '/app/Core/Modules/Installer/Controllers'],
            'Flute\Core\Modules\Installer\Controllers',
        );
        $db = ['driver' => 'mysql', 'host' => 'attacker.example', 'port' => '3306', 'database' => 'x', 'user' => 'x'];

        $taken = $this->stage($app, 'database', $db + ['password' => 'x']);
        self::assertSame(409, $taken->getStatusCode(), (string) $taken->getContent());
        self::assertSame(['database', 'schema', 'tables', 'account'], config('installer.params.done'));
        self::assertSame(409, $this->stage($app, 'starter', ['starter' => ''])->getStatusCode());
        self::assertSame(409, $this->stage($app, 'extras', [])->getStatusCode());
        $locale = config('lang.locale');
        $language = $this->post($app, '/install/language', ['lang' => $locale === 'ru' ? 'en' : 'ru']);
        self::assertSame(409, $language->getStatusCode(), (string) $language->getContent());
        self::assertSame($locale, config('lang.locale'));
        self::assertSame(409, $this->post($app, '/install/cron', [])->getStatusCode());

        $site = [
            'email' => $owner->email,
            'login' => $owner->login,
            'site_name' => 'Arena',
            'site_url' => 'https://arena.test',
        ];
        self::assertSame(422, $this->stage($app, 'account', $site + ['password' => 'wrong-pass-1'])->getStatusCode());
        self::assertFalse(user()->isLoggedIn());

        $resumed = $this->stage($app, 'account', $site + ['password' => self::PASSWORD]);
        self::assertSame(200, $resumed->getStatusCode(), (string) $resumed->getContent());
        self::assertSame($owner->id, user()->getCurrentUser()?->id);
        // The next request: an unfinished install restores no signed-in user.
        user()->clearCurrentUser();
        self::assertSame(200, $this->stage($app, 'starter', ['starter' => ''])->getStatusCode());

        self::assertSame(409, $this->stage($app, 'database', $db + ['password' => 'x'])->getStatusCode());
        $this->forgetPasswordTries();
    }

    public function test_a_stranger_spending_their_tries_does_not_lock_the_owner_out(): void
    {
        $app = $this->bootApp('/install');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->forgetPasswordTries();
        $owner = $this->unfinishedInstallWithOwner();
        router()->registerAttributeRoutes(
            [BASE_PATH . '/app/Core/Modules/Installer/Controllers'],
            'Flute\Core\Modules\Installer\Controllers',
        );
        $site = [
            'email' => $owner->email,
            'login' => $owner->login,
            'site_name' => 'Arena',
            'site_url' => 'https://arena.test',
        ];

        for ($try = 0; $try < 10; $try++) {
            $this->stage($app, 'account', $site + ['password' => 'wrong-pass-' . $try], self::STRANGER);
        }
        $blocked = $this->stage($app, 'account', $site + ['password' => self::PASSWORD], self::STRANGER);
        self::assertSame(422, $blocked->getStatusCode());
        self::assertSame(
            __('def.too_many_requests'),
            json_decode((string) $blocked->getContent(), true)['message'] ?? null,
        );
        self::assertFalse(user()->isLoggedIn());

        $resumed = $this->stage($app, 'account', $site + ['password' => self::PASSWORD]);
        self::assertSame(200, $resumed->getStatusCode(), (string) $resumed->getContent());
        self::assertSame($owner->id, user()->getCurrentUser()?->id);
        $this->forgetPasswordTries();
    }

    public function test_an_owner_the_database_no_longer_holds_does_not_lock_the_install(): void
    {
        $app = $this->bootApp('/install');
        $app->get(DatabaseConnection::class)->getOrm();
        $owner = $this->unfinishedInstallWithOwner();
        db()->delete('users', ['id' => $owner->id])->run();
        router()->registerAttributeRoutes(
            [BASE_PATH . '/app/Core/Modules/Installer/Controllers'],
            'Flute\Core\Modules\Installer\Controllers',
        );
        $db = ['driver' => 'mysql', 'host' => 'attacker.example', 'port' => '3306', 'database' => 'x', 'user' => 'x'];

        $reopened = $this->stage($app, 'database', $db + ['password' => 'x']);
        self::assertNotSame(409, $reopened->getStatusCode(), (string) $reopened->getContent());
        self::assertFalse(config('installer.params.admin_user_exists'));
        self::assertSame(['database', 'schema', 'tables'], config('installer.params.done'));

        $account = $this->stage($app, 'account', ['email' => 'new@example.test', 'password' => 'whatever-1']);
        self::assertNotSame(
            __('install.you.err.owner'),
            json_decode((string) $account->getContent(), true)['message'] ?? null,
        );
    }

    public function test_a_worker_that_loaded_the_install_before_the_owner_existed_still_locks_the_database(): void
    {
        $app = $this->bootApp('/install');
        $app->get(DatabaseConnection::class)->getOrm();
        $owner = $this->unfinishedInstallWithOwner();
        config()->set('installer.params.admin_user_id', (int) $owner->id);

        $this->keepingSavedInstaller(function () use ($app): void {
            config()->save();
            // What this worker loaded at boot, before another one made the owner.
            ( new \ReflectionMethod(config(), 'put') )->invoke(config(), 'installer', [
                'finished' => false,
                'params' => ['done' => ['database', 'schema', 'tables'], 'admin_user_exists' => false],
            ]);
            router()->registerAttributeRoutes(
                [BASE_PATH . '/app/Core/Modules/Installer/Controllers'],
                'Flute\Core\Modules\Installer\Controllers',
            );
            $db = [
                'driver' => 'mysql',
                'host' => 'attacker.example',
                'port' => '3306',
                'database' => 'x',
                'user' => 'x',
            ];

            $taken = $this->stage($app, 'database', $db + ['password' => 'x']);
            self::assertSame(409, $taken->getStatusCode(), (string) $taken->getContent());
            self::assertTrue(config('installer.params.admin_user_exists'));
        });
    }

    public function test_the_owner_is_known_by_its_id_whatever_login_and_flag_the_config_holds(): void
    {
        $this->bootApp('/install')->get(DatabaseConnection::class)->getOrm();
        $owner = $this->unfinishedInstallWithOwner();
        config()->set('installer.params.admin_user_id', (int) $owner->id);
        config()->set('installer.params.admin_login', 'phpunit_renamed');
        config()->set('installer.params.admin_user_exists', false);

        $this->keepingSavedInstaller(static function () use ($owner): void {
            self::assertTrue(app(OwnerSetup::class)->isOwned());
            self::assertTrue(config('installer.params.admin_user_exists'));
            self::assertSame($owner->login, config('installer.params.admin_login'));
            self::assertSame($owner->id, app(OwnerSetup::class)->existing()?->id);
        });
    }

    public function test_a_database_that_does_not_answer_opens_only_to_the_owners_password(): void
    {
        $app = $this->bootApp('/install');
        $app->get(DatabaseConnection::class)->getOrm();
        $this->forgetPasswordTries();
        $owner = $this->unfinishedInstallWithOwner();
        config()->set('installer.params.admin_user_id', (int) $owner->id);
        config()->set('installer.params.admin_password_hash', (string) $owner->password);
        router()->registerAttributeRoutes(
            [BASE_PATH . '/app/Core/Modules/Installer/Controllers'],
            'Flute\Core\Modules\Installer\Controllers',
        );
        $db = ['driver' => 'mysql', 'host' => 'db.invalid', 'port' => '3306', 'database' => 'x', 'user' => 'x'];
        $port = (string) getenv('DB_PORT');

        $this->keepingSavedInstaller(function () use ($app, $db, $port): void {
            config()->save();
            $this->pointDatabaseAt('1');

            try {
                // The controller alone: the installed test site's own middleware reads the database on every page.
                template()->addNamespace('installer', BASE_PATH . 'app/Core/Modules/Installer/Resources/views');
                $request = FluteRequest::create('/install');
                $request->setSession($this->session ??= new Session(new MockArraySessionStorage()));
                $app->get(RequestStack::class)->push($request);
                $page = $app->get(\Flute\Core\Modules\Installer\Controllers\InstallerController::class)->index();
                $app->get(RequestStack::class)->pop();
                self::assertSame(200, $page->getStatusCode());
                self::assertStringContainsString('"dbLost":true', (string) $page->getContent());

                $asked = json_decode((string) $this->stage($app, 'database', $db)->getContent(), true);
                self::assertSame(['owner_password', __('install.run.err.db_lost')], [
                    $asked['field'] ?? null,
                    $asked['message'] ?? null,
                ]);
                $wrong = $this->stage($app, 'database', $db + ['owner_password' => 'wrong-pass-1'], self::STRANGER);
                self::assertSame(409, $wrong->getStatusCode());
                self::assertFalse(app(OwnerSetup::class)->isSignedIn());

                $proved = $this->stage($app, 'database', $db + ['owner_password' => self::PASSWORD]);
                self::assertNotSame(409, $proved->getStatusCode(), (string) $proved->getContent());
                self::assertTrue(app(OwnerSetup::class)->isSignedIn());

                config()->set('installer.params.admin_password_hash', '');
                $old = json_decode((string) $this->stage($app, 'database', $db)->getContent(), true);
                self::assertSame(__('install.run.err.db_lost_old'), $old['message'] ?? null);
            } finally {
                $this->pointDatabaseAt($port);
            }
        });
        $this->forgetPasswordTries();
    }

    /** Tries counted in the cache are spent one at a time: a parallel try never reads the same remainder. */
    public function test_cached_password_tries_are_refused_while_another_try_is_being_counted(): void
    {
        $this->bootApp('/install');
        $this->forgetPasswordTries();
        $tries = new \ReflectionMethod(OwnerSetup::class, 'cachedTries');

        try {
            $held = \Flute\Core\Resilience\Locks::acquire('installer.owner_password', 10);
            self::assertNotNull($held);
            self::assertFalse($tries->invoke(null, self::STRANGER));
            $held->release();

            $spent = 0;
            while ($spent < 10 && $tries->invoke(null, self::STRANGER)) {
                $spent++;
            }
            self::assertSame(5, $spent);
        } finally {
            $this->forgetPasswordTries();
        }
    }

    /** Moves the connections this process already holds to another port of the test server: a database that stops answering. */
    private function pointDatabaseAt(string $port): void
    {
        $_ENV['DB_PORT'] = $_SERVER['DB_PORT'] = $port;
        putenv('DB_PORT=' . $port);
        config()->reload();
        $manager = app(\Flute\Core\Database\DatabaseManager::class);
        $fresh = ( new \ReflectionMethod($manager, 'currentConfig') )->invoke($manager);
        $settings = new \ReflectionProperty(\Cycle\Database\Driver\Driver::class, 'config');
        foreach (dbal()->getDrivers() as $driver) {
            $driver->disconnect();
            $settings->setValue($driver, $settings->getValue($fresh->getDriver($driver->getName())));
        }
    }

    /** Puts the saved installer config back as it was: the next test must not find this one's owner. */
    private function keepingSavedInstaller(\Closure $test): void
    {
        $file = config()->writeDirectory() . '/installer.php';
        $before = is_file($file) ? (string) file_get_contents($file) : null;

        try {
            $test();
        } finally {
            $before === null ? @unlink($file) : file_put_contents($file, $before);
        }
    }

    /** A rerun within five minutes must start from no tries. */
    private function forgetPasswordTries(): void
    {
        // 60 per 300 s for the site counts a token as 5 units, 5 per 300 s for one address as 60.
        foreach ([[5, ''], [60, "\n" . self::OWNER], [60, "\n" . self::STRANGER]] as [$units, $source]) {
            $bucket = base64_encode(hash('sha256', "units\n{$units}\ninstaller_owner_password" . $source, true));
            db()->delete('buckets', ['id' => $bucket])->run();
        }
        // Counted in the cache while the database does not answer.
        $pool = app(\Flute\Core\Cache\CacheManager::class)->getAdapter()->getAdapter();
        $pool->deleteItem('installer_owner_password_site');
        foreach ([self::OWNER, self::STRANGER] as $ip) {
            $pool->deleteItem('installer_owner_password_ip.' . hash('xxh128', $ip));
        }
    }

    private function unfinishedInstallWithOwner(): User
    {
        $owner = new User();
        $owner->login = 'phpunit_own' . bin2hex(random_bytes(3));
        $owner->name = 'PHPUnit Owner';
        $owner->email = $owner->login . '@example.test';
        $owner->password = password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $owner->verified = true;
        $owner->save();

        // A test that finished an install leaves this marker, and with it an unfinished install reads as locked.
        $marker = storage_path('.installed');
        if (is_file($marker)) {
            $this->marker = (string) file_get_contents($marker);
            unlink($marker);
        }

        config()->set('installer.finished', false);
        config()->set('installer.params', [
            'done' => ['database', 'schema', 'tables', 'account'],
            'admin_user_exists' => true,
            'admin_login' => $owner->login,
            'admin_email' => $owner->email,
        ]);

        return $owner;
    }

    /** @param array<string, scalar> $input */
    private function stage(App $app, string $stage, array $input, string $ip = self::OWNER): Response
    {
        return $this->post($app, '/install/run/' . $stage, $input, $ip);
    }

    /** @param array<string, scalar> $input */
    private function post(App $app, string $path, array $input, string $ip = self::OWNER): Response
    {
        $request = FluteRequest::create($path, 'POST', $input, server: ['REMOTE_ADDR' => $ip]);
        $request->setSession($this->session ??= new Session(new MockArraySessionStorage()));
        $app->bind(FluteRequest::class, $request);
        $stack = $app->get(RequestStack::class);
        $stack->push($request);
        $request->request->set('_csrf_token', $app->get(CsrfTokenService::class)->getToken());

        try {
            return $app->get(RouterInterface::class)->dispatch($request);
        } finally {
            $stack->pop();
        }
    }
}
