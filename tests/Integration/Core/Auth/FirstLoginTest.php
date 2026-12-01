<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Modules\Auth\Events\UserLoggedInEvent;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The first session an account ever opens is told apart from every later one. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FirstLoginTest extends IntegrationTestCase
{
    use ModerationHarness;

    /** @var list<int> */
    private array $accounts = [];

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                foreach ($this->accounts as $id) {
                    db()->delete('user_first_logins')->where('user_id', $id)->run();
                }
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_only_the_first_login_of_an_account_is_marked_first(): void
    {
        $app = $this->bootApp('/login');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = $this->account(0);
        $this->accounts[] = $user->id;

        $seen = [];
        events()->addListener(UserLoggedInEvent::NAME, static function (UserLoggedInEvent $event) use (&$seen): void {
            $seen[] = $event->isFirst();
        });
        $auth = $app->get(AuthenticationService::class);

        $auth->authenticateByUserId($user->id);
        $auth->authenticateByUserId($user->id);

        self::assertSame([true, false], $seen);
        self::assertCount(1, db()->select('id')->from('user_first_logins')->where('user_id', $user->id)->fetchAll());
    }
}
