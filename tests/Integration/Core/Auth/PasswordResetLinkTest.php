<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Controllers\PasswordResetController;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PasswordResetLinkTest extends IntegrationTestCase
{
    use ModerationHarness;

    public function test_a_used_expired_or_unknown_link_is_not_offered_the_form(): void
    {
        $this->boot();
        $user = $this->account(0);
        $fresh = $this->token($user, '+1 hour');
        $old = $this->token($user, '-1 minute');

        try {
            self::assertTrue(PasswordResetController::usable($fresh));
            self::assertFalse(PasswordResetController::usable($old), 'expired');
            self::assertFalse(PasswordResetController::usable(bin2hex(random_bytes(32))), 'unknown');

            auth()->resetPasswordToken($fresh, 'Phpunit-Reset-123');
            self::assertFalse(PasswordResetController::usable($fresh), 'used');
        } finally {
            db()->delete('password_reset_tokens')->where('user_id', $user->id)->run();
            $this->dropCreated();
        }
    }

    private function boot(): void
    {
        $this->bootApp('/')->get(DatabaseConnection::class)->getOrm();
    }

    private function token(User $user, string $expiry): string
    {
        $token = app(AuthenticationService::class)->issuePasswordResetToken($user);
        $token->expiry = new \DateTimeImmutable($expiry);
        $token->saveOrFail();

        return (string) $token->rawToken;
    }
}
