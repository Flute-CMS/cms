<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Wire\StudioVersionsSurface;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Named versions are never trimmed, so creating them is bounded per editor. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class NamedVersionThrottleTest extends IntegrationTestCase
{
    public function test_a_named_version_past_the_hourly_limit_is_refused_without_a_write(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $user = new User();
        $user->name = 'PHPUnit Version Throttle';
        $user->email = 'phpunit_version_throttle_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $last = (int) ( db()->select()->from('site_versions')->max('id') ?? 0 );

        try {
            user()->setCurrentUser($user);

            for ($i = 0; $i < StudioVersionsSurface::NAMED_PER_HOUR; $i++) {
                throttler()->throttle(
                    ['action' => 'studio.checkpoint', 'user' => (string) $user->id],
                    StudioVersionsSurface::NAMED_PER_HOUR,
                    3600,
                );
            }

            $ctx = new PageContext(['name' => 'flood'], [], static fn(): bool => true);
            $descriptor = $app->get(StudioVersionsSurface::class)->actions($ctx)->get('checkpoint');
            self::assertNotNull($descriptor);

            $status = null;
            foreach ($descriptor->run($ctx, static fn(): never => throw new \LogicException())->operations() as $op) {
                $status ??= is_array($op['payload'] ?? null) ? $op['payload']['status'] ?? null : null;
            }

            self::assertSame('throttled', $status);
            self::assertSame($last, (int) ( db()->select()->from('site_versions')->max('id') ?? 0 ));
        } finally {
            user()->clearCurrentUser();
            $user->delete();
        }
    }
}
