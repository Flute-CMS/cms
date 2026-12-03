<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

/**
 * Finds a fingerprinted element on a scanned page: a stable id is decisive, else weighted feature similarity.
 * Below THRESHOLD the anchor is lost; near ties go to the fingerprint's ordinal among same-signature elements.
 */
final class AnchorMatcher
{
    public const THRESHOLD = 0.6;

    private const W_ATTRS = 3.0;

    private const W_CLASSES = 3.0;

    private const W_PATH = 3.0;

    private const W_TEXT = 2.0;

    private const W_VIEW = 1.0;

    private const NEAR_TIE = 0.02;

    /** @var array<int, array<string, string>> */
    private array $attrs = [];

    /** @var array<int, ElementFingerprint> */
    private array $described = [];

    /** @var list<int>|null nth-of-type among siblings, 1-based */
    private ?array $nth = null;

    /** @var array<string, list<int>>|null */
    private ?array $byTag = null;

    private readonly bool $marked;

    /**
     * @param list<array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int}> $els
     */
    public function __construct(
        private readonly string $html,
        private readonly array $els,
    ) {
        $this->marked = str_contains($html, ' data-fs-view="');
    }

    public function match(ElementFingerprint $fp): ?int
    {
        $scores = [];
        $best = 0.0;

        foreach ($this->candidates($fp->tag) as $i) {
            $id = ElementFingerprint::stableId($this->attrsOf($i)['id'] ?? '');

            if ($fp->id !== '' && $id === $fp->id) {
                return $i;
            }

            $score = $this->score($fp, $i, $best);

            if ($score >= self::THRESHOLD) {
                $scores[$i] = $score;
                $best = max($best, $score);
            }
        }

        if ($scores === []) {
            return null;
        }

        $ties = array_keys(array_filter($scores, static fn(float $s): bool => $s >= ( $best - self::NEAR_TIE )));

        if (count($ties) > 1) {
            foreach ($ties as $i) {
                if ($this->ordinalOf($i) === $fp->ordinal) {
                    return $i;
                }
            }
        }

        return (int) array_search($best, $scores, true);
    }

    /**
     * 0..1 over the features the fingerprint carries. `$floor` lets the text
     * comparison — the only costly feature — be skipped when it cannot matter.
     */
    public function score(ElementFingerprint $fp, int $i, float $floor = 0.0): float
    {
        $cand = $this->describe($i, false);
        $total = self::W_PATH;
        $sum = self::W_PATH * self::pathScore($fp, $cand);

        if ($fp->attrs !== []) {
            $total += self::W_ATTRS;
            $sum += self::W_ATTRS * self::jaccard(self::pairs($fp->attrs), self::pairs($cand->attrs));
        }

        if ($fp->classes !== []) {
            $total += self::W_CLASSES;
            $sum += self::W_CLASSES * self::jaccard($fp->classes, $cand->classes);
        }

        if ($fp->view !== '' && $this->marked) {
            $total += self::W_VIEW;
            $sum += $fp->view === $cand->view ? self::W_VIEW : 0.0;
        }

        if ($fp->id !== '' && $cand->id !== '') {
            $sum *= 0.5; // a different stable id is a different element
        }

        if ($fp->text !== '') {
            $total += self::W_TEXT;

            if (( ( $sum + self::W_TEXT ) / $total ) >= max(self::THRESHOLD, $floor - self::NEAR_TIE)) {
                $sum += self::W_TEXT * self::textScore($fp->text, HtmlTagScanner::ownText($this->html, $this->els, $i));
            }
        }

        return $sum / $total;
    }

    /** The same features the canvas collects for a picked element. */
    public function describe(int $i, bool $withText = true): ElementFingerprint
    {
        if (!$withText && isset($this->described[$i])) {
            return $this->described[$i];
        }

        $el = $this->els[$i];
        $attrs = $this->attrsOf($i);
        [$root, $path] = $this->pathOf($i);

        $fp = new ElementFingerprint(
            tag: $el['tag'],
            id: ElementFingerprint::stableId($attrs['id'] ?? ''),
            attrs: ElementFingerprint::stableAttrs($el['tag'], $attrs),
            classes: ElementFingerprint::stableClasses($attrs['class'] ?? ''),
            root: $root,
            path: $path,
            text: $withText ? HtmlTagScanner::ownText($this->html, $this->els, $i) : '',
            view: $this->marked ? $this->viewOf($i) : '',
            ordinal: $withText ? $this->ordinalOf($i) : 0,
        );

        return $withText ? $fp : ( $this->described[$i] = $fp );
    }

    /** Index among same-tag elements with the same stable classes, in document order. */
    public function ordinalOf(int $i): int
    {
        $signature = ElementFingerprint::signature($this->els[$i]['tag'], $this->describe($i, false)->classes);
        $ordinal = 0;

        foreach ($this->candidates($this->els[$i]['tag']) as $j) {
            if ($j === $i) {
                return $ordinal;
            }

            if (
                ElementFingerprint::signature($this->els[$j]['tag'], $this->describe($j, false)->classes) === $signature
            ) {
                $ordinal++;
            }
        }

        return $ordinal;
    }

    /** @return array<string, string> */
    private function attrsOf(int $i): array
    {
        return $this->attrs[$i] ??= HtmlTagScanner::attributes($this->html, $this->els[$i]);
    }

    /** @return list<int> */
    private function candidates(string $tag): array
    {
        if ($this->byTag === null) {
            $this->byTag = [];

            foreach ($this->els as $i => $el) {
                $this->byTag[$el['tag']][] = $i;
            }
        }

        return $this->byTag[$tag] ?? [];
    }

    /** @return array{0: string, 1: list<string>} */
    private function pathOf(int $i): array
    {
        $nth = $this->nth();
        $path = [];
        $parent = $this->els[$i]['parent'];

        while ($parent >= 0 && count($path) < ElementFingerprint::PATH_MAX) {
            $attrs = $this->attrsOf($parent);
            $id = ElementFingerprint::stableId($attrs['id'] ?? '');

            if ($id !== '') {
                return ['#' . $id, array_reverse($path)];
            }

            foreach ($attrs as $name => $value) {
                if (ElementFingerprint::rootAttr($name)) {
                    return [ElementFingerprint::root($name . '=' . $value), array_reverse($path)];
                }
            }

            $path[] = $this->els[$parent]['tag'] . ':' . $nth[$parent];
            $parent = $this->els[$parent]['parent'];
        }

        return ['', array_reverse($path)];
    }

    private function viewOf(int $i): string
    {
        for ($at = $i; $at >= 0; $at = $this->els[$at]['parent']) {
            $view = $this->attrsOf($at)['data-fs-view'] ?? '';

            if ($view !== '') {
                return $view;
            }
        }

        return '';
    }

    /** @return list<int> */
    private function nth(): array
    {
        if ($this->nth === null) {
            $counters = [];
            $this->nth = [];

            foreach ($this->els as $el) {
                $key = $el['parent'] . ':' . $el['tag'];
                $counters[$key] = ( $counters[$key] ?? 0 ) + 1;
                $this->nth[] = $counters[$key];
            }
        }

        return $this->nth;
    }

    /** Root counts for 0.4, the steps (closest ancestor first) for 0.6. */
    private static function pathScore(ElementFingerprint $fp, ElementFingerprint $cand): float
    {
        $a = array_reverse($fp->path);
        $b = array_reverse($cand->path);
        $length = max(count($a), count($b));
        $steps = 0.0;

        for ($k = 0; $k < $length; $k++) {
            $x = $a[$k] ?? '';
            $y = $b[$k] ?? '';

            if ($x === $y) {
                $steps += 1.0;
            } elseif ($x !== '' && $y !== '' && strstr($x, ':', true) === strstr($y, ':', true)) {
                $steps += 0.5;
            }
        }

        return ( $fp->root === $cand->root ? 0.4 : 0.0 ) + ( 0.6 * ( $length === 0 ? 1.0 : $steps / $length ) );
    }

    private static function textScore(string $expected, string $actual): float
    {
        if ($expected === $actual) {
            return 1.0;
        }

        if ($actual === '') {
            return 0.0;
        }

        $ratio = ( similar_text($expected, $actual) * 2 ) / ( strlen($expected) + strlen($actual) );

        return $ratio >= 0.6 ? $ratio * 0.8 : 0.0;
    }

    /**
     * @param array<string, string> $attrs
     * @return list<string>
     */
    private static function pairs(array $attrs): array
    {
        $out = [];

        foreach ($attrs as $name => $value) {
            $out[] = $name . '=' . $value;
        }

        return $out;
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function jaccard(array $a, array $b): float
    {
        $union = count(array_unique(array_merge($a, $b)));

        return $union === 0 ? 1.0 : count(array_intersect($a, $b)) / $union;
    }
}
