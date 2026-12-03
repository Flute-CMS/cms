<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Services;

/**
 * One scorer for every text match in the admin palette, so all match kinds rank the same way.
 *
 * 0 = no match. Higher is better: exact 100 · prefix 90 · word prefix 80 ·
 * all words present 70 · another form of the word 65 · substring 60 · subsequence 20–45 (tighter = higher).
 *
 * ponytail: plain subsequence scoring, no typo tolerance — add Damerau
 * distance only if owners keep missing through misspellings.
 */
final class SearchMatch
{
    public static function score(string $query, string ...$texts): int
    {
        $query = self::norm($query);
        if ($query === '') {
            return 0;
        }

        $best = 0;
        foreach ($texts as $text) {
            $text = self::norm($text);
            if ($text !== '') {
                $best = max($best, self::one($query, $text));
            }
        }

        return $best;
    }

    private static function one(string $q, string $t): int
    {
        if ($q === $t) {
            return 100;
        }
        if (str_starts_with($t, $q)) {
            return 90;
        }

        $words = preg_split('/[\s\-_\/·—,.:()]+/u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            if (str_starts_with($word, $q)) {
                return 80;
            }
        }

        $stem = self::stem($q);
        if ($stem !== '') {
            foreach ($words as $word) {
                if (str_starts_with($word, $stem) && abs(mb_strlen($word) - mb_strlen($q)) <= 3) {
                    return 65;
                }
            }
        }

        // "add serv" → "Add a game server": every query word starts some word.
        $parts = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) > 1) {
            $all = true;
            foreach ($parts as $part) {
                $hit = false;
                foreach ($words as $word) {
                    if (str_starts_with($word, $part)) {
                        $hit = true;

                        break;
                    }
                }
                if (!$hit) {
                    $all = false;

                    break;
                }
            }
            if ($all) {
                return 70;
            }
        }

        if (mb_strpos($t, $q) !== false) {
            return 60;
        }

        return self::subsequence($q, $t);
    }

    /** Characters in order with gaps; only for queries of 3+ characters. */
    private static function subsequence(string $q, string $t): int
    {
        $qc = mb_str_split(str_replace(' ', '', $q));
        if (count($qc) < 3) {
            return 0;
        }

        $tc = mb_str_split($t);
        $i = 0;
        $first = -1;
        $last = -1;
        foreach ($tc as $pos => $ch) {
            if ($ch === $qc[$i]) {
                if ($first < 0) {
                    $first = $pos;
                }
                $last = $pos;
                if (++$i === count($qc)) {
                    break;
                }
            }
        }
        if ($i < count($qc)) {
            return 0;
        }

        // Spread limits subsequence noise: tight spans score 45, the loosest kept 20.
        $spread = ( $last - $first + 1 ) / max(1, count($qc));
        if ($spread > 2.2) {
            return 0;
        }

        return max(20, 45 - (int) round(( $spread - 1 ) * 20));
    }

    /**
     * "новость" → "новос", which also starts "новости": one word, another ending.
     *
     * ponytail: cuts the last letters instead of real stemming; add a stemmer if short words start matching noise.
     */
    private static function stem(string $q): string
    {
        $length = mb_strlen($q);
        if ($length < 4 || str_contains($q, ' ')) {
            return '';
        }

        return mb_substr($q, 0, $length - ( $length >= 6 ? 2 : 1 ));
    }

    private static function norm(string $s): string
    {
        return trim(str_replace('ё', 'е', mb_strtolower($s, 'UTF-8')));
    }
}
