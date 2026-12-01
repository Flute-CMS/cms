<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Wire\BalanceHistorySurface;
use Flute\Core\Modules\Profile\Wire\PaymentsSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileTableSurfaceAccessTest extends IntegrationTestCase
{
    public function test_the_finance_tables_open_for_a_signed_in_user_and_stay_closed_to_a_guest(): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit Profile Tables';
        $user->email = 'phpunit_profile_tables_' . bin2hex(random_bytes(5)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->saveOrFail();
        $context = PageContext::permissive();

        try {
            foreach ([new BalanceHistorySurface(), new PaymentsSurface()] as $surface) {
                user()->clearCurrentUser();
                self::assertFalse($surface->authorize($context), $surface->id() . ' as a guest');

                user()->setCurrentUser($user, announce: false);
                self::assertTrue($surface->authorize($context), $surface->id() . ' signed in');
            }
        } finally {
            user()->clearCurrentUser();
            $user->delete();
        }
    }
}
