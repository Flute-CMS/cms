<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Moderation;

use Flute\Core\Moderation\ContentGate;
use Flute\Core\Moderation\TextFilter;
use Flute\Tests\Support\FluteTestCase;

final class TextFilterTest extends FluteTestCase
{
    public function test_a_word_is_caught_through_case_look_alikes_symbols_and_repeats(): void
    {
        $filter = new TextFilter(['замена', 'spam'], []);

        foreach (['З@МЕЕЕНА', 'зaмeнa', 'опять з@мена тут', 'SPAAAM!', 'sp@m'] as $text) {
            self::assertNotNull($filter->blocked($text), $text . ' slipped through');
        }
        self::assertSame('З@МЕЕЕНА', $filter->blocked('ну З@МЕЕЕНА'), 'the word comes back as written');
        self::assertNull($filter->blocked('замены нет'), 'a longer word matched a whole-word entry');
        self::assertNull($filter->blocked('antispam'), 'a word inside another matched');
    }

    public function test_invisible_characters_and_combining_marks_do_not_split_a_word(): void
    {
        $filter = new TextFilter(['спам'], ['дурак']);

        foreach (["сп\u{200B}ам", "с\u{00AD}пам", "сп\u{2060}ам", "спа\u{0301}м"] as $text) {
            self::assertNotNull($filter->blocked($text), json_encode($text) . ' slipped through');
        }
        self::assertSame('ты ******!', $filter->mask("ты ду\u{200B}рак!"));
    }

    public function test_a_trailing_star_is_a_stem_and_masking_keeps_the_rest(): void
    {
        $filter = new TextFilter([], ['спам*', 'дурак']);

        self::assertSame('ты ******** и ******!', $filter->mask('ты спамерша и дуРРак!'));
        self::assertSame('чисто', $filter->mask('чисто'));
        self::assertNull(( new TextFilter([], ['спам*']) )->blocked('спамер'), 'a masked word refused the text');
    }

    public function test_a_word_matches_whole_at_any_edge_and_never_inside_another_or_beside_a_digit(): void
    {
        $filter = new TextFilter(['ass'], []);

        foreach (['ass', 'ASS!', '(ass)', 'you ass.', "line\nass"] as $text) {
            self::assertSame('ass', mb_strtolower((string) $filter->blocked($text)), $text);
        }
        foreach (['class', 'assist', 'ass1', '2ass', 'bass guitar'] as $text) {
            self::assertNull($filter->blocked($text), $text . ' matched inside a word');
        }
    }

    public function test_symbols_in_a_listed_word_are_literal(): void
    {
        $filter = new TextFilter(['a.b', 'c+'], []);

        self::assertNull($filter->blocked('axb'), 'a dot in the list matched any letter');
        self::assertNotNull($filter->blocked('say a.b now'));
        self::assertNull($filter->blocked('cc'), 'a plus in the list became a repeat');
    }

    public function test_a_review_word_is_flagged_but_neither_blocked_nor_masked(): void
    {
        $filter = new TextFilter(['spam'], ['дурак'], ['casino*']);

        self::assertSame('C@SINOS', $filter->flagged('top C@SINOS online'));
        self::assertNull($filter->blocked('casino'));
        self::assertSame('casino', $filter->mask('casino'));
        self::assertNull($filter->flagged('spam'), 'a block word was flagged for review');
        self::assertNull(( new TextFilter([], []) )->flagged('casino'));
    }

    public function test_an_empty_list_matches_nothing(): void
    {
        $filter = new TextFilter(['', '*'], []);

        self::assertNull($filter->blocked('anything at all'));
        self::assertSame('anything', $filter->mask('anything'));
    }

    public function test_normalize_drops_controls_and_zalgo_but_keeps_lines_and_emoji(): void
    {
        $zalgo = "a\u{0301}\u{0302}\u{0303}\u{0304}b";

        self::assertSame("\u{00E1}\u{0302}b", ContentGate::normalize($zalgo));
        self::assertSame("one\ntwo\tthree", ContentGate::normalize("  one\r\ntwo\tthree\u{0007}\u{202E} "));
        self::assertSame("\u{1F468}\u{200D}\u{1F469}", ContentGate::normalize("\u{1F468}\u{200D}\u{1F469}"));
    }

    public function test_a_letter_typed_with_a_combining_mark_is_the_listed_letter(): void
    {
        self::assertSame('йод', ( new TextFilter(['йод'], []) )->blocked(ContentGate::normalize("и\u{0306}од")));
    }
}
