<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Discussion;

use Flute\Core\Discussion\Emoji\EmojiCatalog;
use Flute\Core\Discussion\Emoji\EmojiImages;
use Flute\Core\Discussion\Emoji\EmojiKeys;
use Flute\Core\Discussion\Emoji\EmojiStyle;
use Flute\Core\Discussion\ReactionRules;
use PHPUnit\Framework\TestCase;

final class EmojiSetsTest extends TestCase
{
    public function test_every_catalogue_emoji_is_drawn_by_every_shipped_set(): void
    {
        $root = dirname(__DIR__, 4) . '/public/assets/emoji/';
        $missing = [];
        $standIns = [];
        foreach (EmojiStyle::cases() as $style) {
            $extension = $style->extension();
            if ($extension === null) {
                continue;
            }
            self::assertFileExists($root . $style->value . '/LICENSE', $style->value . ' ships without its licence');
            $seen = [];
            foreach (EmojiCatalog::all() as $row) {
                $file = $root . $style->value . '/' . $row['k'] . '.' . $extension;
                if (!is_file($file)) {
                    $missing[] = $style->value . '/' . $row['k'];

                    continue;
                }
                // Two emoji sharing one picture means one of them was filled with a stand-in.
                $hash = (string) md5_file($file);
                if (isset($seen[$hash])) {
                    $standIns[] = $style->value . '/' . $row['k'] . ' = ' . $seen[$hash];
                }
                $seen[$hash] = $row['k'];
            }
        }

        self::assertSame([], $missing);
        self::assertSame([], $standIns);
        self::assertGreaterThan(500, count(EmojiCatalog::all()));
    }

    public function test_the_suggested_reactions_and_the_defaults_are_in_the_catalogue(): void
    {
        foreach ([...EmojiKeys::SUGGESTED, '👍', '❤️', '🔥', '😂', '😢'] as $emoji) {
            self::assertTrue(EmojiCatalog::has($emoji), $emoji);
        }
    }

    public function test_names_cover_the_catalogue_and_fall_back_to_english(): void
    {
        $keys = array_column(EmojiCatalog::all(), 'k');
        self::assertSame([], array_diff($keys, array_keys(EmojiCatalog::names('ru'))));
        self::assertSame(EmojiCatalog::names('en'), EmojiCatalog::names('uz'));
        self::assertSame(EmojiCatalog::names('en'), EmojiCatalog::names('../etc'));
    }

    public function test_a_file_key_ignores_the_variation_selector(): void
    {
        self::assertSame('2764', EmojiCatalog::fileKey('❤️'));
        self::assertSame('2764', EmojiCatalog::fileKey('❤'));
        self::assertSame('1f3f3-200d-1f308', EmojiCatalog::fileKey('🏳️‍🌈'));
        self::assertSame('❤️', EmojiCatalog::canonical('❤'));
        self::assertNull(EmojiCatalog::canonical('a'));
    }

    public function test_the_sequence_finds_whole_emoji_in_text(): void
    {
        preg_match_all(EmojiImages::SEQUENCE, 'ok 👍🏽 and 🏳️‍🌈, 1️⃣ 🇷🇺 ❤️ © plain', $m);

        self::assertSame(['👍🏽', '🏳️‍🌈', '1️⃣', '🇷🇺', '❤️'], $m[0]);
    }

    public function test_only_a_few_emoji_make_a_large_comment(): void
    {
        self::assertTrue(EmojiImages::onlyEmoji('😂'));
        self::assertTrue(EmojiImages::onlyEmoji(" 🔥 🔥\n"));
        self::assertFalse(EmojiImages::onlyEmoji('😂😂😂😂'));
        self::assertFalse(EmojiImages::onlyEmoji('ok 😂'));
        self::assertFalse(EmojiImages::onlyEmoji(''));
    }

    public function test_text_mapping_skips_tags_code_and_attributes(): void
    {
        $html = '<p title="x">a <code>a</code> <a href="/a">a</a></p><pre>a</pre>';

        self::assertSame('<p title="x">B <code>a</code> <a href="/a">B</a></p><pre>a</pre>', EmojiImages::eachText($html, static fn(string $text): string => str_replace(
            'a',
            'B',
            $text,
        )));
    }

    public function test_typed_reaction_keys_are_parsed_and_typed_back(): void
    {
        $keys = ReactionRules::parseKeys("👍 ❤, like  sticker_12\n🏳️‍🌈 <b> Like");

        self::assertSame(['u1f44d', 'u2764_fe0f', 'like', 'sticker_12', 'u1f3f3_fe0f_200d_1f308'], $keys);
        self::assertSame('👍 ❤️ like sticker_12 🏳️‍🌈', ReactionRules::formatKeys($keys));
        self::assertSame([], ReactionRules::parseKeys('  '));
    }
}
