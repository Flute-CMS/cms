<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Wire\WireEngine;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use stdClass;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WireRecordGuardTest extends IntegrationTestCase
{
    public function test_a_public_surface_record_guard_is_enforced(): void
    {
        $this->bootApp();
        $ran = false;
        $registry = ( new ActionRegistry() )->register(ActionDescriptor::make('touch')
            ->authorizeRecord(static fn(): object => new stdClass(), 'records.edit', null)
            ->handler(static function () use (&$ran): ActionResult {
                $ran = true;

                return ActionResult::make();
            }));

        try {
            WireEngine::executor()->execute($registry, 'touch', new PageContext([], [], static fn(): bool => true));
            self::fail('The record guard was skipped.');
        } catch (AccessDeniedHttpException) {
            self::assertFalse($ran);
        }
    }
}
