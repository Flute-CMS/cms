<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Home\Setup\SetupStep;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A step not done yet is probed once per short window, and again right after an admin save forgets the window.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SetupChecklistCacheTest extends IntegrationTestCase
{
    public function test_pending_step_is_probed_once_until_forgotten(): void
    {
        $this->bootApp('/');
        SetupChecklist::forgetPending();

        $probes = 0;
        $key = 'phpunit-' . bin2hex(random_bytes(4));
        $list = ( new SetupChecklist() )->register(new SetupStep(
            $key,
            't',
            'd',
            '/admin',
            'admin',
            static function () use (&$probes): bool {
                $probes++;

                return false;
            },
        ));
        $can = static fn(string $permission): bool => true;

        try {
            self::assertFalse($list->evaluate($can)[0]['done']);
            self::assertFalse($list->evaluate($can)[0]['done']);
            self::assertSame(1, $probes);

            SetupChecklist::forgetPending();
            $list->evaluate($can);
            self::assertSame(2, $probes);
        } finally {
            SetupChecklist::forgetPending();
        }
    }
}
