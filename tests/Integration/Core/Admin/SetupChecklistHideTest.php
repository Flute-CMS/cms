<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Onboarding\OnboardingController;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * An admin without admin.boss hides the setup checklist for themselves; the project-wide flag stays untouched.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SetupChecklistHideTest extends IntegrationTestCase
{
    public function test_narrow_admin_hides_the_checklist_only_for_themselves(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $checklist = $app->get(SetupChecklist::class);
        $wasDismissed = $checklist->isDismissed();

        $user = new User();
        $user->name = 'PHPUnit Setup Hide';
        $user->email = 'phpunit_setup_hide_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();

        try {
            user()->clearCurrentUser();
            user()->setCurrentUser($user);

            ( new OnboardingController() )->hideSetup($checklist);

            self::assertSame($wasDismissed, $checklist->isDismissed());
            $fresh = User::query()->where('id', $user->id)->fetchOne();
            self::assertTrue(OnboardingState::has($fresh, OnboardingState::SETUP_DONE));
        } finally {
            user()->clearCurrentUser();
            User::query()->where('id', $user->id)->fetchOne()?->delete();
        }
    }
}
