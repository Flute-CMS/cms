<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Controllers\ProfileFramesController;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileImageUploadTest extends IntegrationTestCase
{
    private ?int $userId = null;

    protected function tearDown(): void
    {
        if ($this->userId !== null) {
            db()->delete('users', ['id' => $this->userId])->run();
        }
        parent::tearDown();
    }

    public function test_a_file_that_is_not_a_picture_is_answered_422_and_the_avatar_stays(): void
    {
        $this->bootApp('/profile/cosmetics/image', 'POST')->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit Avatar';
        $user->email = 'phpunit_avatar_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->avatar = 'assets/img/no_avatar.webp';
        $user->save();
        $this->userId = $user->id;
        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        $source = (string) tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($source, '<?php system($_GET[0]);');
        request()->request->replace(['field' => 'avatar']);
        request()->files->replace(['image' => new UploadedFile($source, 'me.png', null, null, true)]);

        $response = app(ProfileFramesController::class)->uploadImage(request());

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            'assets/img/no_avatar.webp',
            db()->select('avatar')->from('users')->where('id', $user->id)->run()->fetchColumn(),
        );
    }
}
