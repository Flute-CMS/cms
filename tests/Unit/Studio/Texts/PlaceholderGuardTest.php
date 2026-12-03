<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Texts;

use Flute\Core\Localization\PlaceholderGuard;
use Flute\Tests\Support\FluteTestCase;

final class PlaceholderGuardTest extends FluteTestCase
{
    public function test_finds_colon_percent_and_icu_placeholders(): void
    {
        self::assertSame([':name'], PlaceholderGuard::placeholders('Hello, :name! It is 12:30, see http://x'));
        self::assertSame(['%count%'], PlaceholderGuard::placeholders('%count% items'));
        self::assertSame(
            ['{count}', '{user}'],
            PlaceholderGuard::placeholders('{count, plural, one {# item} other {# items for {user}}}'),
        );
    }

    public function test_lists_every_lost_placeholder(): void
    {
        self::assertSame([':name', '%count%'], PlaceholderGuard::missing('Hi :name, %count% new', 'Hi there'));
        self::assertSame([], PlaceholderGuard::missing('Hi :name', 'Привет, :name'));
        self::assertSame(['{count}'], PlaceholderGuard::missing('{count, plural, one {# x} other {# y}}', 'many'));
    }

    public function test_html_limited_to_original_tags_without_the_right(): void
    {
        $original = 'Read <a href="/rules">the rules</a> and <b>agree</b>';

        self::assertTrue(PlaceholderGuard::htmlAllowed($original, 'See <a href="/rules">rules</a>, <b>ok</b>', false));
        self::assertFalse(PlaceholderGuard::htmlAllowed($original, '<a href="javascript:alert(1)">x</a>', false));
        self::assertFalse(PlaceholderGuard::htmlAllowed($original, '<b onclick="x()">agree</b>', false));
        self::assertFalse(PlaceholderGuard::htmlAllowed('Plain text', 'Plain <img src=x onerror=alert(1)', false));
        self::assertFalse(PlaceholderGuard::htmlAllowed('Plain text', 'Plain <script>alert(1)</script>', false));
        self::assertTrue(PlaceholderGuard::htmlAllowed('Plain text', 'a < b and 3<4', false));
        self::assertTrue(PlaceholderGuard::htmlAllowed('Plain text', '<script>ok()</script>', true));
    }

    public function test_pattern_matches_text_rendered_with_parameters(): void
    {
        $re = '/' . PlaceholderGuard::pattern('Welcome back, :name (%count% new)') . '/u';

        self::assertSame(1, preg_match($re, 'Welcome back, Иван (3 new)'));
        self::assertSame(0, preg_match($re, 'Welcome back, Иван'));
        self::assertSame(0, preg_match($re, 'Say: Welcome back, Иван (3 new)'));
    }

    public function test_pattern_matches_each_pipe_plural_branch(): void
    {
        $re = self::re(':count item|:count items');

        self::assertSame(1, preg_match($re, '1 item'));
        self::assertSame(1, preg_match($re, '5 items'));
        self::assertSame(0, preg_match($re, '5 things'));
        self::assertSame(0, preg_match($re, 'items'));
    }

    public function test_pattern_drops_symfony_interval_prefixes(): void
    {
        $re = self::re('{0} No messages|{1} One message from :name|]1,Inf[ :count messages|[-Inf,0[ broken');

        self::assertSame(1, preg_match($re, 'No messages'));
        self::assertSame(1, preg_match($re, 'One message from Ann'));
        self::assertSame(1, preg_match($re, '7 messages'));
        self::assertSame(1, preg_match($re, 'broken'));
        self::assertSame(0, preg_match($re, 'No message'));
        self::assertSame(0, preg_match($re, 'Unrelated text'));
    }

    public function test_pattern_matches_the_branch_symfony_actually_renders(): void
    {
        $translator = new \Symfony\Component\Translation\IdentityTranslator();
        $template = '{0} Nothing yet|{1} :count reply|]1,Inf[ :count replies';
        $re = self::re($template);

        foreach ([0, 1, 12] as $count) {
            $rendered = $translator->trans($template, ['%count%' => $count, ':count' => $count]);

            self::assertStringNotContainsString('|', $rendered);
            self::assertSame(1, preg_match($re, $rendered), $rendered);
        }
    }

    public function test_pattern_expands_icu_plural_and_select(): void
    {
        $plural = self::re('You have {count, plural, =0 {no items} one {# item} other {# items for {user}}}.');

        self::assertSame(1, preg_match($plural, 'You have no items.'));
        self::assertSame(1, preg_match($plural, 'You have 1 item.'));
        self::assertSame(1, preg_match($plural, 'You have 4 items for Ann.'));
        self::assertSame(0, preg_match($plural, 'You have 4 things.'));

        $select = self::re('{gender, select, female {She} male {He} other {They}} liked {title}');

        self::assertSame(1, preg_match($select, 'She liked Post'));
        self::assertSame(1, preg_match($select, 'They liked Post'));
        self::assertSame(0, preg_match($select, 'It liked Post'));
    }

    private static function re(string $template): string
    {
        return '/' . PlaceholderGuard::pattern($template) . '/u';
    }
}
