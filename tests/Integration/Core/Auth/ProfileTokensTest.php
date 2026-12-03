<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Flute\Core\Modules\Profile\Controllers\ProfileSessionsController;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\DevicesCard;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileTokensTest extends IntegrationTestCase
{
    public function test_the_owner_sees_each_token_with_its_use_and_revokes_them_one_by_one(): void
    {
        $this->bootApp('/profile/tokens/1/revoke', 'POST')->get(DatabaseConnection::class)->getOrm();
        $owner = $this->user();
        $stranger = $this->user();
        $tokens = app(PersonalAccessTokenService::class);

        try {
            $app = $tokens->issue($owner, 'Phone app');
            $oauth = $tokens->issue($owner, 'OAuth: Example', ['openid'], 3600, 'example-client');
            $app->token->updateLastUsed('10.1.2.3', 0);
            $foreign = $tokens->issue($stranger, 'Not yours');
            user()->setCurrentUser($owner);

            $card = ( new DevicesCard() )->getContent($owner);
            self::assertStringContainsString('Phone app', $card);
            self::assertStringContainsString('OAuth: Example', $card);
            self::assertStringContainsString(__('profile.overview.devices_section.token_unused'), $card);
            self::assertStringContainsString('profile/tokens/' . $oauth->token->id . '/revoke', $card);

            $controller = new ProfileSessionsController(app(SessionDeviceService::class));
            $request = FluteRequest::create('/profile/tokens', 'POST');

            self::assertSame(404, $controller->revokeToken($request, $foreign->token->id)->getStatusCode());
            self::assertNotNull($tokens->resolve($foreign->plainTextToken));

            $after = $controller->revokeToken($request, $oauth->token->id);
            self::assertSame(200, $after->getStatusCode());
            self::assertNull($tokens->resolve($oauth->plainTextToken));
            self::assertNotNull($tokens->resolve($app->plainTextToken));
            self::assertStringNotContainsString('OAuth: Example', (string) $after->getContent());
        } finally {
            user()->clearCurrentUser();
            foreach ([$owner, $stranger] as $user) {
                db()->delete('personal_access_tokens', ['user_id' => $user->id])->run();
                $user->delete();
            }
        }
    }

    private function user(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Tokens';
        $user->email = 'phpunit_tokens_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->saveOrFail();

        return $user;
    }
}
