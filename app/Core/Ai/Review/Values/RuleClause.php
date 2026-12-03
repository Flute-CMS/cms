<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Review\Values;

final class RuleClause
{
    public const OFF = 'off';
    public const SUGGEST = 'suggest';
    public const AUTO = 'auto';

    /**
     * @param string $id the clause's id at the owner of the rules (not its number)
     * @param string $text plain text of the clause, ≤ 1500
     * @param list<array{kind: string, seconds: ?int, note: ?string}> $sanctions the scale: first offence, second, …
     * @param string $mode what the owner lets a review do with this clause: off | suggest | auto
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $number,
        public readonly string $title,
        public readonly string $text,
        public readonly string $url,
        public readonly array $sanctions = [],
        public readonly string $mode = self::SUGGEST,
    ) {
    }

    public function cite(): string
    {
        return self::caption(( $this->number !== null ? $this->number . ' ' : '' ) . $this->title);
    }

    /**
     * One form for a clause's caption, "2.3 Title": stored findings and other sources also write "п. 2.3: title"
     * or "cl. 2.3 \"Title\"".
     */
    public static function caption(string $cite): string
    {
        $cite = trim($cite);
        if (!preg_match(
            '/^(?:(?:п|пп|cl|§)\.?\s*)?(\d+(?:\.\d+)*)\.?\s*[:\-–—]?\s*["«„“]?(.*?)["»“”]?$/u',
            $cite,
            $m,
        )) {
            return $cite;
        }
        $title = $m[2] === '' ? '' : ' ' . mb_strtoupper(mb_substr($m[2], 0, 1)) . mb_substr($m[2], 1);

        return $m[1] . $title;
    }
}
