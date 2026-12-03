<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Localization;

use Flute\Core\Localization\CommunityPhraseGuard;
use Flute\Tests\Support\FluteTestCase;

final class CommunityPhraseGuardTest extends FluteTestCase
{
    public function test_a_dropped_placeholder_is_rejected(): void
    {
        self::assertFalse(CommunityPhraseGuard::valid('Hello, :name', 'Hello'));
        self::assertFalse(CommunityPhraseGuard::valid('%count% items', 'items'));
        self::assertFalse(CommunityPhraseGuard::valid('Delete {name}?', 'Delete?'));
        self::assertFalse(CommunityPhraseGuard::valid('%s files', 'files'));
    }

    public function test_an_injected_script_tag_is_rejected(): void
    {
        self::assertFalse(CommunityPhraseGuard::valid(
            '<a href="/x">open</a>',
            '<a href="javascript:alert(1)">open</a>',
        ));
        self::assertFalse(CommunityPhraseGuard::valid(
            '<a href="/x">open</a>',
            '<a href="/x">open</a><script>x</script>',
        ));
    }

    public function test_an_unclosed_tag_the_browser_would_finish_is_rejected(): void
    {
        self::assertFalse(CommunityPhraseGuard::valid('Save', 'Save <img src=x onerror=alert(1) '));
        self::assertFalse(CommunityPhraseGuard::valid('<b>Save</b>', '<b>Save</b> <!-- x'));
        self::assertFalse(CommunityPhraseGuard::valid('A < B', 'A <img src=x onerror=alert(1) '));
        self::assertTrue(CommunityPhraseGuard::valid('A < B', 'A < B taip'));
    }

    public function test_a_language_may_have_another_number_of_plural_forms(): void
    {
        self::assertTrue(CommunityPhraseGuard::valid(
            '<b>:count</b> item|<b>:count</b> items',
            '<b>:count</b> dalykas|<b>:count</b> dalykai|<b>:count</b> dalykų',
        ));
        self::assertTrue(CommunityPhraseGuard::valid(':count item|:count items', ':count 個'));
        self::assertFalse(CommunityPhraseGuard::valid('Save', 'Išsaugoti|Saugoti'));
        self::assertFalse(CommunityPhraseGuard::valid('one|many', 'a|b|c|d|e|f|g'));
        self::assertFalse(CommunityPhraseGuard::valid('one|many', 'vienas|<b>daug'));
    }

    public function test_a_valid_translation_passes(): void
    {
        self::assertTrue(CommunityPhraseGuard::valid('Hello, :name', 'Bonjour, :name'));
        self::assertTrue(CommunityPhraseGuard::valid('%count% items', 'предметов: %count%'));
        self::assertTrue(CommunityPhraseGuard::valid('%s files', '%s fichiers'));
        self::assertTrue(CommunityPhraseGuard::valid('%1$s of %2$s', '%1$s sur %2$s'));
        self::assertTrue(CommunityPhraseGuard::valid('one item|many items', 'un item|des items'));
        self::assertTrue(CommunityPhraseGuard::valid('Click <a href="/x">here</a>', 'Cliquez <a href="/x">ici</a>'));
    }

    public function test_a_different_printf_conversion_is_rejected(): void
    {
        self::assertFalse(CommunityPhraseGuard::valid('%s files', '%d files'));
    }

    public function test_placeholders_cover_all_four_families(): void
    {
        self::assertSame(
            ['%1$s', '%count%', ':name', '{count}'],
            CommunityPhraseGuard::placeholders('Hi :name, %count% left, {count} of %1$s'),
        );
    }
}
