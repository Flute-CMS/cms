<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\OwnerRecoveryRefusedException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Modules\Auth\Controllers\OwnerRecoveryController;
use Flute\Core\Modules\Auth\Services\OwnerRecovery;
use Flute\Core\Modules\Auth\Services\OwnerRecoveryVerdict;
use Flute\Core\Modules\Auth\Wire\OwnerRecoverySurface;
use Flute\Core\Router\Middlewares\MaintenanceMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OwnerRecoveryTest extends IntegrationTestCase
{
    private const OLD = 'Old-owner-pass-1';

    private const NEW = 'New-owner-pass-2';

    /** @var list<int> */
    private array $users = [];

    /** @var list<int> */
    private array $roles = [];

    private int $notificationsFrom = 0;

    /** @var list<int> owners that were there before the test and get its notices */
    private array $notified = [];

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(OwnerRecovery::path());
    }

    protected function tearDown(): void
    {
        @unlink(OwnerRecovery::path());

        try {
            if (function_exists('db') && $this->users !== []) {
                $users = new Parameter($this->users);
                $roles = new Parameter($this->roles ?: [0]);
                foreach (['user_devices', 'user_roles', 'password_reset_tokens', 'verification_tokens'] as $table) {
                    db()->delete($table)->where('user_id', 'IN', $users)->run();
                }
                db()
                    ->delete('notifications')
                    ->where('id', '>', $this->notificationsFrom)
                    ->where('user_id', 'IN', new Parameter([...$this->users, ...$this->notified]))
                    ->run();
                db()
                    ->delete('audit_logs')
                    ->where('action', 'auth.owner_recovered')
                    ->where('entity_id', 'IN', $users)
                    ->run();
                db()->delete('role_permissions')->where('role_id', 'IN', $roles)->run();
                db()->delete('users')->where('id', 'IN', $users)->run();
                db()->delete('roles')->where('id', 'IN', $roles)->run();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_the_whole_way_sets_the_password_ends_every_session_and_removes_the_file(): void
    {
        $this->boot();
        $owner = $this->account('admin.boss');
        $second = $this->account('admin.boss');
        $owner->two_factor_secret = 'phpunit-secret';
        $owner->two_factor_confirmed_at = new \DateTimeImmutable();
        $owner->save();
        db()
            ->insert('user_devices')
            ->values([
                'user_id' => $owner->id,
                'device_details' => 'phpunit',
                'ip' => '10.0.0.1',
            ])
            ->run();
        $recovery = app(OwnerRecovery::class);

        $code = $recovery->issue();
        self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{4}(-[0-9A-HJKMNP-TV-Z]{4}){3}$/', $code);
        $this->writeProof("\u{FEFF}  {$code}\r\n");
        $sessionBefore = session()->getId();

        self::assertSame(OwnerRecoveryVerdict::Passed, $this->verdict($recovery));
        self::assertNotSame($sessionBefore, session()->getId(), 'the session is migrated after the check');
        self::assertFalse($recovery->fileLeft(), 'the proof file is deleted after the check');
        $this->choose($recovery, $owner);

        $recovery->reset(self::NEW, withoutTwoFactor: true);

        $row = db()
            ->select('password', 'two_factor_confirmed_at')
            ->from('users')
            ->where('id', $owner->id)
            ->fetchAll()[0];
        self::assertTrue(password_verify(self::NEW, (string) $row['password']));
        self::assertNull($row['two_factor_confirmed_at']);
        $devices = db()->select()->from('user_devices')->where('user_id', $owner->id)->count();
        self::assertSame(0, $devices, 'every session of the account ended');
        $audit = db()
            ->select()
            ->from('audit_logs')
            ->where('action', 'auth.owner_recovered')
            ->where('entity_id', $owner->id)
            ->count();
        self::assertSame(1, $audit);
        foreach ([$owner, $second] as $told) {
            self::assertGreaterThan(
                0,
                db()
                    ->select()
                    ->from('notifications')
                    ->where('user_id', $told->id)
                    ->where('id', '>', $this->notificationsFrom)
                    ->count(),
                'every owner is told',
            );
        }
        self::assertTrue(password_verify(self::OLD, $this->hash($second)));
        self::assertFalse($recovery->hasPassed());
    }

    public function test_no_file_or_a_wrong_code_does_not_pass(): void
    {
        $this->boot();
        $recovery = app(OwnerRecovery::class);
        $code = $recovery->issue();

        self::assertSame(OwnerRecoveryVerdict::Missing, $this->verdict($recovery));
        $this->writeProof(strtolower($code));
        self::assertSame(OwnerRecoveryVerdict::Mismatch, $this->verdict($recovery), 'the code is compared exactly');
        $this->writeProof($code . ' ' . $code);
        self::assertSame(OwnerRecoveryVerdict::Mismatch, $this->verdict($recovery));
        $this->writeProof(str_repeat($code, 40));
        self::assertSame(OwnerRecoveryVerdict::Mismatch, $this->verdict($recovery), 'an oversized file never matches');
        self::assertFalse($recovery->hasPassed());
    }

    public function test_the_code_of_another_browser_does_not_pass(): void
    {
        $this->boot();
        $recovery = app(OwnerRecovery::class);
        $theirs = $recovery->issue();
        session()->clear();
        $mine = $recovery->issue();
        self::assertNotSame($theirs, $mine);
        $this->writeProof($theirs);

        self::assertSame(OwnerRecoveryVerdict::Mismatch, $this->verdict($recovery));
        self::assertFalse($recovery->hasPassed());
    }

    public function test_a_shared_session_without_the_browser_cookie_neither_sees_nor_passes_the_code(): void
    {
        $this->boot();
        $recovery = app(OwnerRecovery::class);
        $code = $recovery->issue();
        $this->writeProof($code);
        cookie()->remove('flute_recovery');

        self::assertNull($recovery->code());
        self::assertSame(OwnerRecoveryVerdict::Expired, $this->verdict($recovery));
        self::assertFalse($recovery->hasPassed());
        self::assertFileExists(OwnerRecovery::path());
    }

    public function test_an_expired_code_does_not_pass_and_its_file_is_removed(): void
    {
        $this->boot();
        $recovery = app(OwnerRecovery::class);
        $code = $recovery->issue();
        session()->set('owner_recovery', [...session()->get('owner_recovery'), 'at' => time() - OwnerRecovery::TTL]);
        $this->writeProof($code);

        self::assertNull($recovery->code());
        self::assertTrue($recovery->hasExpiredCode());
        self::assertSame(OwnerRecoveryVerdict::Expired, $this->verdict($recovery));
        self::assertFalse($recovery->hasPassed());
        self::assertFalse($recovery->fileLeft());
    }

    public function test_opening_the_page_with_an_expired_code_removes_its_file_only(): void
    {
        $this->boot();
        $surface = app(OwnerRecoverySurface::class);
        $code = $surface->card()['code'];
        session()->set('owner_recovery', [...session()->get('owner_recovery'), 'at' => time() - OwnerRecovery::TTL]);

        $this->writeProof('SOMEONE-ELSES-CODE');
        self::assertSame(['step' => 'expired', 'leftover' => false], $surface->card());
        self::assertFileExists(OwnerRecovery::path(), 'a file with another code is not this browser\'s to delete');

        $this->writeProof($code);
        self::assertSame(['step' => 'expired', 'leftover' => false], $surface->card());
        self::assertFileDoesNotExist(OwnerRecovery::path());

        $this->writeProof($code);
        $renewed = $this->html($this->act($surface, 'renew'));
        self::assertStringContainsString('data-step="code"', $renewed);
        self::assertStringNotContainsString($code, $renewed);
        self::assertFileDoesNotExist(OwnerRecovery::path());
    }

    public function test_an_expired_check_cannot_set_a_password(): void
    {
        $this->boot();
        $owner = $this->account('admin.boss');
        $recovery = $this->passed();
        $this->choose($recovery, $owner);
        $pass = session()->get('owner_recovery_pass');
        session()->set('owner_recovery_pass', ['at' => time() - OwnerRecovery::TTL] + $pass);

        $this->expectException(OwnerRecoveryRefusedException::class);
        try {
            $recovery->reset(self::NEW, withoutTwoFactor: false);
        } finally {
            self::assertTrue(password_verify(self::OLD, $this->hash($owner)));
        }
    }

    public function test_a_check_sets_one_password_even_when_the_session_is_replayed(): void
    {
        $this->boot();
        $owner = $this->account('admin.boss');
        $other = $this->account('admin.boss');
        $recovery = $this->passed();
        session()->set('owner_recovery_pass', ['user' => null] + session()->get('owner_recovery_pass'));
        $beforeChoice = session()->all();
        self::assertTrue($recovery->choose($owner->id));
        self::assertFalse($recovery->choose($other->id), 'a bound check is never moved to another account');
        $afterChoice = session()->all();

        $recovery->reset(self::NEW, withoutTwoFactor: false);

        session()->replace($afterChoice);
        $this->assertRefused(static fn() => $recovery->reset('Third-pass-333', withoutTwoFactor: false));
        session()->replace($beforeChoice);
        self::assertTrue($recovery->choose($other->id));
        $this->assertRefused(static fn() => $recovery->reset('Third-pass-333', withoutTwoFactor: false));

        self::assertTrue(password_verify(self::NEW, $this->hash($owner)));
        self::assertTrue(password_verify(self::OLD, $this->hash($other)));
    }

    public function test_a_link_in_place_of_the_file_never_counts(): void
    {
        $this->boot();
        $recovery = app(OwnerRecovery::class);
        $code = $recovery->issue();
        $target = sys_get_temp_dir() . '/flute-recovery-target-' . bin2hex(random_bytes(4));
        file_put_contents($target, $code);

        try {
            self::assertTrue(symlink($target, OwnerRecovery::path()));
            self::assertSame(OwnerRecoveryVerdict::Missing, $this->verdict($recovery));
            self::assertFalse($recovery->hasPassed());
        } finally {
            @unlink(OwnerRecovery::path());
            @unlink($target);
        }
    }

    public function test_only_an_owner_account_can_be_chosen(): void
    {
        $this->boot();
        $admin = $this->account('admin', 'admin.users', 'admin.system');
        $temporary = $this->account('admin.boss');
        $temporary->isTemporary = true;
        $temporary->save();
        $recovery = $this->passed();
        session()->set('owner_recovery_pass', ['user' => null] + session()->get('owner_recovery_pass'));

        $offered = array_map(static fn(User $u): int => $u->id, $recovery->owners());
        self::assertNotContains($admin->id, $offered);
        self::assertNotContains($temporary->id, $offered);
        self::assertFalse($recovery->choose($admin->id));
        self::assertFalse($recovery->choose($temporary->id));

        $surface = app(OwnerRecoverySurface::class);
        $this->act($surface, 'choose', ['user' => (string) $admin->id]);
        self::assertNull(session()->get('owner_recovery_pass')['user']);

        // A session bound to an account that loses the right is void.
        session()->set('owner_recovery_pass', ['user' => $admin->id] + session()->get('owner_recovery_pass'));
        $this->assertRefused(static fn() => $recovery->reset(self::NEW, withoutTwoFactor: false));
        self::assertTrue(password_verify(self::OLD, $this->hash($admin)));
        self::assertTrue(password_verify(self::OLD, $this->hash($temporary)));
    }

    public function test_nothing_tells_about_accounts_before_the_check(): void
    {
        $this->boot();
        $owner = $this->account('admin.boss');
        $surface = app(OwnerRecoverySurface::class);

        $card = $surface->card();
        self::assertSame('code', $card['step']);
        $html = (string) view('flute::components.owner-recovery.card', $card);
        self::assertStringNotContainsString((string) $owner->login, $html);
        self::assertStringNotContainsString($owner->name, $html);

        $this->act($surface, 'choose', ['user' => (string) $owner->id]);
        $this->assertRefused(static fn() => app(OwnerRecovery::class)->reset(self::NEW, withoutTwoFactor: false));
        self::assertTrue(password_verify(self::OLD, $this->hash($owner)));
    }

    public function test_checks_are_limited_per_address(): void
    {
        $this->boot();
        $recovery = app(OwnerRecovery::class);
        $recovery->issue();

        for ($i = 0; $i < OwnerRecovery::ATTEMPTS; $i++) {
            self::assertSame(OwnerRecoveryVerdict::Missing, $this->verdict($recovery));
        }

        $this->expectException(TooManyRequestsException::class);
        $recovery->check();
    }

    public function test_nothing_works_before_the_site_is_installed(): void
    {
        $this->boot();
        config()->set('installer.finished', false);
        app(\Flute\Core\Modules\Installer\Services\InstallerConfig::class)->refresh();

        $response = app(OwnerRecoveryController::class)->show();
        self::assertSame(404, $response->getStatusCode());

        foreach (['check', 'renew', 'choose', 'reset'] as $action) {
            try {
                $this->act(app(OwnerRecoverySurface::class), $action, [
                    'password' => self::NEW,
                    'password_confirmation' => self::NEW,
                ]);
                self::fail($action . ' ran before installation');
            } catch (ActionUnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_nothing_works_when_the_owner_turned_it_off(): void
    {
        $this->boot();
        config()->set('auth.owner_recovery', false);

        self::assertSame(404, app(OwnerRecoveryController::class)->show()->getStatusCode());

        foreach (['check', 'renew', 'choose', 'reset'] as $action) {
            try {
                $this->act(app(OwnerRecoverySurface::class), $action, [
                    'password' => self::NEW,
                    'password_confirmation' => self::NEW,
                ]);
                self::fail($action . ' ran while turned off');
            } catch (ActionUnauthorizedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_page_is_never_stored_for_other_visitors_and_stays_open_in_maintenance(): void
    {
        $this->boot();
        $response = app(OwnerRecoveryController::class)->show();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertFalse(app(PageCacheStore::class)->shouldStore(app(FluteRequest::class), $response));

        config()->set('app.maintenance_mode', true);
        $request = FluteRequest::create(OwnerRecoveryController::PATH);
        $passed = ( new MaintenanceMiddleware() )->handle($request, static fn() => new Response('through'));
        self::assertSame('through', $passed->getContent());

        $wire = FluteRequest::create('/wire?_surface=' . OwnerRecoverySurface::ID, 'POST');
        $passed = ( new MaintenanceMiddleware() )->handle($wire, static fn() => new Response('through'));
        self::assertSame('through', $passed->getContent());
    }

    public function test_the_surface_walks_the_states(): void
    {
        $this->boot();
        $owner = $this->account('admin.boss');
        $surface = app(OwnerRecoverySurface::class);
        $code = $surface->card()['code'];

        self::assertStringContainsString('data-step="code"', $this->html($this->act($surface, 'check')));
        $this->writeProof('WRONG-CODE');
        self::assertStringContainsString(
            __('owner-recovery.problems.mismatch', ['file' => OwnerRecovery::FILE]),
            strip_tags($this->html($this->act($surface, 'check'))),
        );
        $this->writeProof($code);
        $html = $this->html($this->act($surface, 'check'));
        self::assertMatchesRegularExpression('/data-step="(choose|password)"/', $html);
        if (str_contains($html, 'data-step="choose"')) {
            self::assertStringContainsString('data-step="password"', $this->html($this->act($surface, 'choose', [
                'user' => (string) $owner->id,
            ])));
        }

        $short = $this->act($surface, 'reset', ['password' => 'x', 'password_confirmation' => 'x']);
        self::assertContains('flute:form.errors', array_column($short->operations(), 'event'));

        config()->set('auth.only_modal', true);
        $done = $this->html($this->act($surface, 'reset', [
            'password' => self::NEW,
            'password_confirmation' => self::NEW,
        ]));
        self::assertStringContainsString('data-step="done"', $done);
        self::assertStringContainsString(
            'data-modal-open="auth-modal"',
            $done,
            'sign-in opens the window where there is no login page',
        );
        self::assertStringNotContainsString(self::NEW, $done);
        self::assertTrue(password_verify(self::NEW, $this->hash($owner)));
    }

    private function boot(): void
    {
        $app = $this->bootApp('/wire', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        // The wire form asks for a session CSRF token once the page has written the session.
        $app->get(FluteRequest::class)->setSession(session());
        $stack = $app->get(\Symfony\Component\HttpFoundation\RequestStack::class);
        if ($stack->getCurrentRequest() === null) {
            $stack->push($app->get(FluteRequest::class));
        }
        $app->get(FluteRequest::class)->server->set(
            'REMOTE_ADDR',
            '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254),
        );
        $this->notificationsFrom = (int) db()->select()->from('notifications')->max('id');
        $this->notified = array_map(static fn(User $u): int => $u->id, app(OwnerRecovery::class)->owners());
    }

    private function account(string ...$permissions): User
    {
        $role = new Role();
        $role->name = 'phpunit_owner_' . bin2hex(random_bytes(3));
        $role->priority = 1;
        $role->save();
        $this->roles[] = $role->id;
        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            self::assertInstanceOf(Permission::class, $permission, $name);
            $role->addPermission($permission);
        }
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Owner ' . bin2hex(random_bytes(3));
        $user->login = 'phpowner' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_owner_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->setPassword(self::OLD);
        $user->save();
        $this->users[] = $user->id;
        $user->addRole($role);
        $user->save();

        return $user;
    }

    private function passed(): OwnerRecovery
    {
        $recovery = app(OwnerRecovery::class);
        $this->writeProof($recovery->issue());
        self::assertSame(OwnerRecoveryVerdict::Passed, $this->verdict($recovery));

        return $recovery;
    }

    private function choose(OwnerRecovery $recovery, User $owner): void
    {
        if ($recovery->chosen()?->id !== $owner->id) {
            self::assertTrue($recovery->choose($owner->id));
        }
    }

    private function verdict(OwnerRecovery $recovery): OwnerRecoveryVerdict
    {
        return $recovery->check();
    }

    private function writeProof(string $content): void
    {
        @unlink(OwnerRecovery::path());
        file_put_contents(OwnerRecovery::path(), $content);
    }

    private function hash(User $user): string
    {
        return (string) (
            db()->select('password')->from('users')->where('id', $user->id)->fetchAll()[0]['password'] ?? ''
        );
    }

    private function assertRefused(\Closure $call): void
    {
        try {
            $call();
            self::fail('the reset was not refused');
        } catch (OwnerRecoveryRefusedException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @param array<string, mixed> $input */
    private function act(OwnerRecoverySurface $surface, string $action, array $input = []): ActionResult
    {
        $context = PageContext::permissive($input);

        return $surface->actions($context)->get($action)->run($context, $this->resolve(...));
    }

    private function resolve(string $class): callable
    {
        $handler = app($class);
        self::assertIsCallable($handler);

        return $handler;
    }

    private function html(ActionResult $result): string
    {
        foreach ($result->operations() as $op) {
            if ($op['event'] === 'flute:component.replace') {
                return (string) $op['payload']['html'];
            }
        }

        return '';
    }
}
