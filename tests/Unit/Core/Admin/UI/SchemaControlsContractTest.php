<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Tests\Support\ProjectFiles;
use PHPUnit\Framework\TestCase;

/** Admin schema views keep the kit's own controls and the hooks screens rely on. */
final class SchemaControlsContractTest extends TestCase
{
    private const ADMIN = __DIR__ . '/../../../../../app/Core/Modules/Admin';
    private const SCHEMA = self::ADMIN . '/Resources/views/ui/schema/';

    public function test_no_admin_view_draws_a_native_date_or_time_input(): void
    {
        $found = [];
        foreach (ProjectFiles::under(self::ADMIN, '.blade.php') as $file) {
            if (str_contains($file, '/Platform/')) {
                continue;
            }
            if (preg_match('/<input[^>]*type="(date|time|datetime-local)"/', (string) file_get_contents($file)) === 1) {
                $found[] = basename($file);
            }
        }

        self::assertSame([], $found, 'use admin::ui.schema.partials.date-control');
    }

    public function test_a_page_header_and_a_card_offer_a_more_menu(): void
    {
        self::assertStringContainsString(
            '<x-admin::more-menu',
            (string) file_get_contents(self::SCHEMA . 'more-menu.blade.php'),
        );
        $card = (string) file_get_contents(self::SCHEMA . 'card.blade.php');
        self::assertStringContainsString("getProp('menu'", $card);
        self::assertStringContainsString('<x-admin::more-menu :items="$menu" quiet', $card);
    }

    public function test_the_empty_state_action_may_open_a_surface(): void
    {
        $empty = (string) file_get_contents(self::SCHEMA . 'table-empty.blade.php');
        self::assertStringContainsString("data-flute-surface-open=\"{{ \$emptyAction['surface'] }}\"", $empty);
    }

    public function test_an_admin_form_leaves_validation_messages_to_the_kit(): void
    {
        $form = (string) file_get_contents(self::SCHEMA . 'form.blade.php');
        self::assertStringContainsString('novalidate', $form);
        self::assertStringContainsString('data-msg-required', $form);
    }
}
