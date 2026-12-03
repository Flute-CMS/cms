<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\User;

use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\UI\PageContext;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;

/**
 * Admin GDPR danger actions are registered and gated by admin.users plus a per-record guard.
 */
final class UserGdprActionGatingTest extends FluteTestCase
{
    public function test_export_action_is_registered_and_gated(): void
    {
        $descriptor = $this->actions()->get('exportUserData');

        self::assertNotNull($descriptor, 'exportUserData action must be registered');
        self::assertSame(['admin.users'], $descriptor->permissions());
        self::assertTrue($descriptor->hasRecordGuard(), 'export must carry a per-record gate');
    }

    public function test_erase_action_is_registered_and_gated(): void
    {
        $descriptor = $this->actions()->get('eraseUserData');

        self::assertNotNull($descriptor, 'eraseUserData action must be registered');
        self::assertSame(['admin.users'], $descriptor->permissions());
        self::assertTrue($descriptor->hasRecordGuard(), 'irreversible erase must carry a per-record gate');
    }

    private function actions(): \Flute\Admin\UI\Action\ActionRegistry
    {
        $page = ( new ReflectionClass(PlayerCardPage::class) )->newInstanceWithoutConstructor();
        $ctx = ( new ReflectionClass(PageContext::class) )->newInstanceWithoutConstructor();

        return $page->actions($ctx);
    }
}
