<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Core\UI\Providers\UIKitServiceProvider;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Admin components register as global <x-*> aliases with no collision check; a name shared with the core kit forks it.
 * This list may only shrink: a new shadowing admin component must be a deliberate, reviewed act.
 */
final class AdminKitShadowContractTest extends FluteTestCase
{
    /**
     * Shrink this list — never extend it without a reason in the PR.
     *
     * @var list<string>
     */
    private const SHADOWED = [
        'alert',
        'badge',
        'button',
        'card',
        'fields.checkbox',
        'fields.input',
        'fields.select',
        'fields.textarea',
        'fields.toggle',
        'forms.field',
        'forms.label',
        'link',
        'modal',
        'radio-group',
        'radio-group-item',
        'tab-body',
        'tab-content',
        'tab-heading',
        'tabs',
    ];

    public function test_shadow_list_is_exactly_what_is_on_disk(): void
    {
        $dir = dirname(__DIR__, 4) . '/app/Core/Modules/Admin/Resources/views/components';
        $kit = array_keys(UIKitServiceProvider::coreComponents());

        $adminAliases = [];
        foreach (ProjectFiles::under($dir, '.blade.php') as $file) {
            $relative = str_replace([$dir . DIRECTORY_SEPARATOR, '.blade.php'], '', $file);
            $adminAliases[] = str_replace(DIRECTORY_SEPARATOR, '.', $relative);
        }

        $shadowed = array_values(array_intersect($adminAliases, $kit));
        sort($shadowed);
        $expected = self::SHADOWED;
        sort($expected);

        self::assertSame($expected, $shadowed, 'An admin component started (or stopped) shadowing a core-kit alias.');
    }

    public function test_the_help_hint_no_longer_shadows_the_kit_popover(): void
    {
        $dir = dirname(__DIR__, 4) . '/app/Core/Modules/Admin/Resources/views/components';

        self::assertFileDoesNotExist($dir . '/popover.blade.php', 'the admin "?" hint must not claim <x-popover>');
        self::assertFileExists($dir . '/help-tip.blade.php');
    }
}
