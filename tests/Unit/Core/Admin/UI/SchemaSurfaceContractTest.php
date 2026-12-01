<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Tests\Support\FluteTestCase;

/**
 * Modal, popover and sidebar share one surface view; these tests pin the per-kind switches. No drawer: banned in admin.
 */
final class SchemaSurfaceContractTest extends FluteTestCase
{
    private const SCHEMA = '/app/Core/Modules/Admin/Resources/views/ui/schema/';

    public function test_each_kind_is_a_thin_shim(): void
    {
        $root = dirname(__DIR__, 5) . self::SCHEMA;

        foreach (['modal', 'popover', 'sidebar'] as $kind) {
            $source = trim((string) file_get_contents($root . $kind . '.blade.php'));
            self::assertSame(
                "@include('admin::ui.schema.surface', ['kind' => '" . $kind . "'])",
                $source,
                $kind . ' must delegate to the shared surface body',
            );
        }
    }

    public function test_shared_body_keeps_every_per_kind_switch(): void
    {
        $body = (string) file_get_contents(dirname(__DIR__, 5) . self::SCHEMA . 'surface.blade.php');

        foreach ([
            // sidebar renders <aside>, everything else <div>
            "\$kind === 'sidebar' ? 'aside' : 'div'",
            // a popover is anchored and never modal, and has no backdrop/close
            "\$kind === 'popover' ? \$component->getProp('anchor') : null",
            "\$hasBackdrop = \$kind !== 'popover'",
            "\$hasClose = \$kind !== 'popover'",
            // a fixed sidebar is a landmark column, not a dialog
            "\$isFixed     = \$mode === 'fixed'",
            "\$role = \$isFixed ? 'complementary' : 'dialog'",
            // the runtime contract the JS binds to
            'data-flute-surface',
            'data-surface-dismiss',
            'data-focus-trap',
            'flute-surface__panel',
        ] as $needle) {
            self::assertStringContainsString($needle, $body, $needle);
        }
    }

    public function test_default_placements_match_the_pre_merge_views(): void
    {
        $body = (string) file_get_contents(dirname(__DIR__, 5) . self::SCHEMA . 'surface.blade.php');

        self::assertStringNotContainsString("'drawer'", $body);
        self::assertFileDoesNotExist(dirname(__DIR__, 5) . self::SCHEMA . 'drawer.blade.php');
        self::assertStringContainsString("'popover' => 'bottom'", $body);
        self::assertStringContainsString("'sidebar' => 'left'", $body);
    }
}
