<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Exception;

use Flute\Core\Debug\Exception\FluteExceptionIcons;
use Flute\Core\Debug\Exception\FluteExceptionLang;
use Flute\Core\Debug\Exception\FluteExceptionView;
use PHPUnit\Framework\TestCase;

final class FluteExceptionViewTest extends TestCase
{
    public function test_copy_button_carries_escaped_text_label_and_both_icons(): void
    {
        $view = new FluteExceptionView(new FluteExceptionLang('en'));

        self::assertSame(
            '<button type="button" class="fx-copy" data-fx-copy-text="a&lt;b&quot;c" title="Copy path" aria-label="Copy path">'
            . FluteExceptionIcons::svg('copy', 14)
            . FluteExceptionIcons::svg('check', 14)
            . '</button>',
            $view->copyButton('a<b"c', 'action.copy_path'),
        );
    }

    public function test_icon_defaults_to_fifteen_pixels(): void
    {
        $icon = ( new FluteExceptionView(new FluteExceptionLang('en')) )->icon('copy');

        self::assertStringContainsString('width="15" height="15"', $icon);
    }

    public function test_script_strings_include_the_copied_state(): void
    {
        $strings = ( new FluteExceptionLang('en') )->forScript();

        self::assertSame('Copied', $strings['action.copied']);
        self::assertSame('Copy failed', $strings['action.copy_failed']);
    }
}
