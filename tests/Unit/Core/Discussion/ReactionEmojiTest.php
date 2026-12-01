<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Discussion;

use Flute\Core\Discussion\Reactions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReactionEmojiTest extends TestCase
{
    #[DataProvider('emoji')]
    public function test_an_emoji_round_trips_through_its_key(string $emoji, string $key): void
    {
        self::assertSame($key, Reactions::emojiKey($emoji));
        self::assertSame($emoji, Reactions::emojiOf($key));
    }

    /** @return iterable<string, array{string, string}> */
    public static function emoji(): iterable
    {
        yield 'plain' => ['😂', 'u1f602'];
        yield 'with a variation selector' => ['❤️', 'u2764_fe0f'];
        yield 'with a skin tone' => ['👍🏽', 'u1f44d_1f3fd'];
        yield 'flag' => ['🇷🇺', 'u1f1f7_1f1fa'];
    }

    public function test_text_and_ordinary_keys_are_not_emoji(): void
    {
        foreach (['a', '<b>', '', '😂😂😂😂😂😂😂'] as $text) {
            self::assertNull(Reactions::emojiKey($text), $text);
        }
        foreach (['like', 'up', 'u41', 'u3c_62'] as $key) {
            self::assertNull(Reactions::emojiOf($key), $key);
        }
    }
}
