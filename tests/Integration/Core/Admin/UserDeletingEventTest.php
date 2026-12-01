<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\User\Handlers\DeleteUserAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserDeletingEvent;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Whatever lives outside the database learns of a deleted account while its rows still exist. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UserDeletingEventTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_listener_sees_the_account_before_it_is_gone(): void
    {
        $app = $this->bootApp('/admin/players');
        $app->get(DatabaseConnection::class)->getOrm();
        $target = $this->account(0);
        $id = $target->id;

        $present = null;
        events()->addListener(UserDeletingEvent::NAME, static function (UserDeletingEvent $event) use (
            &$present,
        ): void {
            $present = User::findByPK($event->user->id) !== null;
        });

        ( new DeleteUserAction() )(new PageContext(['id' => $id], [], static fn(): bool => true));

        self::assertTrue($present);
        self::assertNotNull(
            db()->select('deleted_at')->from('users')->where('id', $id)->run()->fetch()['deleted_at'] ?? null,
        );
    }
}
