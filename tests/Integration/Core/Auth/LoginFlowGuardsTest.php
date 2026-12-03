<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Events\LoginValidatingEvent;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The login flow as the /wire surface runs it: real events, throttler, session and accounts. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LoginFlowGuardsTest extends IntegrationTestCase
{
    private const PASSWORD = 'Str0ng-pass-phrase';

    public function test_a_listener_that_rejects_the_login_keeps_the_session_closed(): void
    {
        $server = $this->boot();
        $server->set('REMOTE_ADDR', $this->freshIp());
        $user = $this->user();
        $credentials = PageContext::permissive(['loginOrEmail' => $user->login, 'password' => self::PASSWORD]);
        $seen = null;
        $veto = static function (LoginValidatingEvent $event) use (&$seen): void {
            $seen = $event->get('loginOrEmail');
            $event->reject('closed for maintenance');
        };

        try {
            events()->addListener(LoginValidatingEvent::NAME, $veto);
            $refused = app(LoginFlow::class)->login($credentials);

            self::assertSame($user->login, $seen);
            self::assertContains('closed for maintenance', $this->toasts($refused));
            self::assertNull(session()->get('user_id'));

            events()->removeListener(LoginValidatingEvent::NAME, $veto);
            app(LoginFlow::class)->login($credentials);

            self::assertSame($user->id, (int) session()->get('user_id'));
        } finally {
            $user->delete();
        }
    }

    public function test_a_listener_error_on_a_field_refuses_the_login(): void
    {
        $server = $this->boot();
        $server->set('REMOTE_ADDR', $this->freshIp());
        $user = $this->user();

        try {
            events()->addListener(LoginValidatingEvent::NAME, static function (LoginValidatingEvent $event): void {
                $event->addError('loginOrEmail', 'not here');
            });

            $result = app(LoginFlow::class)->login(PageContext::permissive([
                'loginOrEmail' => $user->login,
                'password' => self::PASSWORD,
            ]));

            self::assertContains('flute:form.errors', $this->events($result));
            self::assertNull(session()->get('user_id'));
        } finally {
            $user->delete();
        }
    }

    public function test_a_listener_that_stops_validation_without_a_message_still_refuses(): void
    {
        $server = $this->boot();
        $server->set('REMOTE_ADDR', $this->freshIp());
        $user = $this->user();

        try {
            events()->addListener(LoginValidatingEvent::NAME, static function (LoginValidatingEvent $event): void {
                $event->stopValidation = true;
            });

            app(LoginFlow::class)->login(PageContext::permissive([
                'loginOrEmail' => $user->login,
                'password' => self::PASSWORD,
            ]));

            self::assertNull(session()->get('user_id'));
        } finally {
            $user->delete();
        }
    }

    public function test_wrong_codes_for_one_account_stop_it_from_any_address_and_spare_another_account(): void
    {
        $server = $this->boot();
        $target = $this->user();
        $bystander = $this->user();
        $flow = app(LoginFlow::class);
        $wrongCode = PageContext::permissive(['twoFactorCode' => '000000']);

        try {
            // 4 addresses x 5 guesses: each address stays under its own budget, the account spends all of its.
            for ($guess = 0; $guess < 20; $guess++) {
                if (( $guess % 5 ) === 0) {
                    $server->set('REMOTE_ADDR', $this->freshIp());
                    $this->freshSessionPendingFor($target);
                }
                self::assertContains('flute:form.errors', $this->events($flow->verifyTwoFactor($wrongCode)));
            }

            $server->set('REMOTE_ADDR', $this->freshIp());
            $this->freshSessionPendingFor($target);
            $refused = $flow->verifyTwoFactor($wrongCode);

            self::assertContains(__('auth.too_many_requests'), $this->toasts($refused));
            self::assertNull(session()->get(TwoFactorService::PENDING_USER_KEY));

            $this->freshSessionPendingFor($bystander);
            self::assertContains('flute:form.errors', $this->events($flow->verifyTwoFactor($wrongCode)));
        } finally {
            $target->delete();
            $bystander->delete();
        }
    }

    private function boot(): \Symfony\Component\HttpFoundation\ServerBag
    {
        $app = $this->bootApp('/wire', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app->get(FluteRequest::class)->server;
    }

    private function freshSessionPendingFor(User $user): void
    {
        session()->clear();
        app(TwoFactorService::class)->armPendingChallenge($user->id);
    }

    private function freshIp(): string
    {
        return '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254);
    }

    /** @return list<string> */
    private function events(ActionResult $result): array
    {
        return array_map(static fn(array $op): string => $op['event'], $result->operations());
    }

    /** @return list<string> */
    private function toasts(ActionResult $result): array
    {
        $messages = [];
        foreach ($result->operations() as $op) {
            if ($op['event'] === 'flute:toast') {
                $messages[] = (string) $op['payload']['message'];
            }
        }

        return $messages;
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Login Flow';
        $user->login = 'flow' . bin2hex(random_bytes(5));
        $user->email = $user->login . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword(self::PASSWORD);
        $user->saveOrFail();

        return $user;
    }
}
