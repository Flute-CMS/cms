<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

/**
 * The site's word lists. A word matches after both sides are folded the same way (case, ё,
 * look-alike letters, digits and symbols standing for letters, repeated letters), so "З@мееена"
 * still meets "змена"; a trailing `*` makes it a stem ("спам*" also catches "спамер").
 */
final class TextFilter
{
    /** Latin and symbol look-alikes folded into the Cyrillic letter they imitate. */
    /** Invisible format characters and lone combining marks: left out of matching, so "сп\u{200B}ам" is "спам". */
    private const IGNORED = '/\A[\p{Cf}\p{Mn}]\z/u';

    private const FOLD = [
        'a' => 'а',
        'b' => 'в',
        'c' => 'с',
        'e' => 'е',
        'h' => 'н',
        'k' => 'к',
        'm' => 'м',
        'o' => 'о',
        'p' => 'р',
        't' => 'т',
        'x' => 'х',
        'y' => 'у',
        'ё' => 'е',
        '@' => 'а',
        '0' => 'о',
        '3' => 'з',
        '6' => 'б',
        '$' => 'с',
    ];

    private readonly ?string $block;

    private readonly ?string $mask;

    private readonly ?string $review;

    /**
     * @param list<string> $block a match refuses the text
     * @param list<string> $mask a match is replaced with asterisks
     * @param list<string> $review a match lets the text in, held for a moderator
     */
    public function __construct(array $block, array $mask, array $review = [])
    {
        $this->block = self::regex($block);
        $this->mask = self::regex($mask);
        $this->review = self::regex($review);
    }

    /** Built once per set of lists: a request that admits many texts folds the words once. */
    public static function fromConfig(): self
    {
        static $built = null;
        static $for = null;
        $lists = [
            config('moderation.filter_block', ''),
            config('moderation.filter_mask', ''),
            config('moderation.filter_review', ''),
        ];
        $key = serialize($lists);
        if ($built === null || $for !== $key) {
            $built = new self(...array_map(self::words(...), $lists));
            $for = $key;
        }

        return $built;
    }

    /** The first word of the block list the text holds, as written in the text; null = clean. */
    public function blocked(string $text): ?string
    {
        return $this->first($this->block, $text);
    }

    /** The first word of the review list the text holds, as written in the text. */
    public function flagged(string $text): ?string
    {
        return $this->first($this->review, $text);
    }

    public function mask(string $text): string
    {
        $spans = $this->spans($this->mask, $text);
        if ($spans === []) {
            return $text;
        }
        $chars = mb_str_split($text);
        foreach ($spans as [$start, $length]) {
            for ($i = $start; $i < ( $start + $length ); $i++) {
                $chars[$i] = '*';
            }
        }

        return implode('', $chars);
    }

    private function first(?string $regex, string $text): ?string
    {
        $first = $this->spans($regex, $text)[0] ?? null;

        return $first === null ? null : mb_substr($text, $first[0], $first[1]);
    }

    /** @return list<array{int, int}> character offset and length in the original text */
    private function spans(?string $regex, string $text): array
    {
        if ($regex === null || $text === '') {
            return [];
        }
        // Folded text keeps, for every folded letter, where its run starts and ends in the original.
        $folded = '';
        $from = [];
        $to = [];
        $previous = null;
        foreach (mb_str_split($text) as $i => $char) {
            if (preg_match(self::IGNORED, $char) === 1) {
                continue;
            }
            $letter = self::fold($char);
            if ($letter === $previous && preg_match('/\p{L}/u', $letter) === 1) {
                $to[count($to) - 1] = $i;
                continue;
            }
            $folded .= $letter;
            $from[] = $i;
            $to[] = $i;
            $previous = $letter;
        }

        $spans = [];
        if (preg_match_all($regex, $folded, $found, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }
        foreach ($found[0] as [$match, $offset]) {
            $first = mb_strlen(substr($folded, 0, $offset));
            $last = $first + mb_strlen($match) - 1;
            $spans[] = [$from[$first], $to[$last] - $from[$first] + 1];
        }

        return $spans;
    }

    private static function fold(string $char): string
    {
        $lower = mb_strtolower($char);

        return self::FOLD[$lower] ?? $lower;
    }

    /** @param list<string> $words */
    private static function regex(array $words): ?string
    {
        $patterns = [];
        foreach ($words as $word) {
            $stem = str_ends_with($word, '*');
            $letters = '';
            $previous = null;
            foreach (mb_str_split(rtrim($word, '*')) as $char) {
                if (preg_match(self::IGNORED, $char) === 1) {
                    continue;
                }
                $letter = self::fold($char);
                if ($letter !== $previous || preg_match('/\p{L}/u', $letter) !== 1) {
                    $letters .= $letter;
                }
                $previous = $letter;
            }
            if ($letters !== '') {
                $patterns[] = preg_quote($letters, '/') . ( $stem ? '[\p{L}\p{N}]*' : '(?![\p{L}\p{N}])' );
            }
        }

        return $patterns === [] ? null : '/(?<![\p{L}\p{N}])(?:' . implode('|', $patterns) . ')/u';
    }

    /** @return list<string> one word per line or comma */
    private static function words(mixed $listed): array
    {
        $words = is_array($listed) ? $listed : preg_split('/[\n,]+/', (string) $listed);

        return array_values(array_filter(array_map(
            static fn(mixed $word): string => trim((string) $word),
            (array) $words,
        )));
    }
}
