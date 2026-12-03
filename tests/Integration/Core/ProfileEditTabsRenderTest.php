<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Tabs\Edit\AccountTab;
use Flute\Core\Modules\Profile\Tabs\Edit\NotificationsTab;
use Flute\Core\Modules\Profile\Tabs\Edit\SocialTab;
use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The profile-edit views only print: every tab and the socials fragment render from the data handed to them. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileEditTabsRenderTest extends IntegrationTestCase
{
    public function test_the_edit_tabs_and_the_socials_fragment_render(): void
    {
        $this->bootApp('/profile/settings')->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit Edit';
        $user->login = 'edit' . bin2hex(random_bytes(4));
        $user->email = 'phpunit_edit_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->setPassword('Password123456!');
        $user->saveOrFail();

        try {
            user()->setCurrentUser($user);

            self::assertStringContainsString('saveChannels', (string) ( new NotificationsTab() )->getContent($user));
            self::assertStringContainsString('requestDataExport', (string) ( new AccountTab() )->getContent($user));
            self::assertStringContainsString('us-form-social', ( new SocialTab() )->getContent($user));
            self::assertStringContainsString(
                'us-form-social',
                (string) app(ProfileEditSurface::class)->renderFragment('profile-socials', PageContext::permissive()),
            );
        } finally {
            user()->clearCurrentUser();
            db()->delete('users', ['id' => $user->id])->run();
        }
    }
}
