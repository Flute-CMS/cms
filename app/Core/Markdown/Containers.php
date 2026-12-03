<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use Parsedown;

/**
 * The block containers of the site's Markdown: `:::spoiler Title`, `:::quote Name | /link`, and `:::note|warning|tip`
 * with an optional title after the word. A bare `:::` closes the nearest one; containers nest.
 *
 * Titles and names are plain text. The body is parsed as Markdown by the same converter,
 * so safe mode covers it; {@see Parser} sanitizes the result once more.
 */
final class Containers extends Parsedown
{
    private const KINDS = 'spoiler|quote|note|warning|tip';

    public function __construct()
    {
        // Ahead of Table, the other block that may start with a colon.
        array_unshift($this->BlockTypes[':'], 'Container');
    }

    /**
     * A tag typed into escaped Markdown stays one piece of text: an address inside it is not turned into a link.
     *
     * @param mixed $Excerpt
     * @return ?array<string, mixed>
     */
    protected function inlineMarkup($Excerpt)
    {
        if (
            ( $this->markupEscaped || $this->safeMode )
            && is_array($Excerpt)
            && is_string($Excerpt['text'] ?? null)
            && preg_match('/^<\w[\w-]*+(?:[ ]*+' . $this->regexHtmlAttribute . ')*+[ ]*+\/?>/s', $Excerpt['text'], $m)
                === 1
        ) {
            return ['element' => ['text' => $m[0]], 'extent' => strlen($m[0])];
        }

        return parent::inlineMarkup($Excerpt);
    }

    /**
     * `\<` is the character itself, as in CommonMark: the admin editor writes it before anything
     * that could be read as a tag. The converter's own list of escapable characters lacks it.
     *
     * @param mixed $Excerpt
     * @return ?array<string, mixed>
     */
    protected function inlineEscapeSequence($Excerpt)
    {
        if (is_array($Excerpt) && is_string($Excerpt['text'] ?? null) && ( $Excerpt['text'][1] ?? '' ) === '<') {
            return ['element' => ['text' => '<'], 'extent' => 2];
        }

        return parent::inlineEscapeSequence($Excerpt);
    }

    /**
     * @param array{text: string, body: string, indent: int} $Line
     * @return ?array<string, mixed>
     */
    protected function blockContainer($Line): ?array
    {
        if (preg_match('/^:::[ ]*(' . self::KINDS . ')(?:[ ]+(.*))?$/u', $Line['text'], $matches) !== 1) {
            return null;
        }

        return [
            'kind' => $matches[1],
            'title' => trim($matches[2] ?? ''),
            'lines' => [],
            'depth' => 0,
            'element' => ['name' => 'div'],
        ];
    }

    /**
     * @param array{text: string, body: string, indent: int} $Line
     * @param array<string, mixed> $Block
     * @return ?array<string, mixed>
     */
    protected function blockContainerContinue($Line, array $Block): ?array
    {
        if (isset($Block['complete'])) {
            return null;
        }

        if (isset($Block['interrupted'])) {
            array_push($Block['lines'], ...array_fill(0, (int) $Block['interrupted'], ''));
            unset($Block['interrupted']);
        }

        if (rtrim($Line['text']) === ':::') {
            if ($Block['depth'] === 0) {
                $Block['complete'] = true;

                return $Block;
            }
            $Block['depth']--;
        } elseif (preg_match('/^:::[ ]*(?:' . self::KINDS . ')\b/u', $Line['text']) === 1) {
            $Block['depth']++;
        }
        $Block['lines'][] = $Line['body'];

        return $Block;
    }

    /**
     * An unclosed container runs to the end of the text.
     *
     * @param array<string, mixed> $Block
     * @return array<string, mixed>
     */
    protected function blockContainerComplete(array $Block): array
    {
        $body = [
            'name' => 'div',
            'handler' => ['function' => 'linesElements', 'argument' => $Block['lines'], 'destination' => 'elements'],
        ];
        $title = (string) $Block['title'];

        $Block['element'] = match ($Block['kind']) {
            'spoiler' => [
                'name' => 'details',
                'attributes' => ['class' => 'md-spoiler'],
                'elements' => [['name' => 'summary', 'text' => $title === '' ? self::spoilerLabel() : $title], $body],
            ],
            'quote' => [
                'name' => 'blockquote',
                'attributes' => ['class' => 'md-quote'],
                'elements' => [$body, ...self::author($title)],
            ],
            default => [
                'name' => 'aside',
                'attributes' => ['class' => 'md-callout md-callout--' . $Block['kind']],
                'elements' => [
                    ...(
                        $title === ''
                            ? []
                            : [['name' => 'p', 'attributes' => ['class' => 'md-callout__title'], 'text' => $title]]
                    ),
                    $body,
                ],
            ],
        };

        return $Block;
    }

    private static function spoilerLabel(): string
    {
        try {
            return function_exists('__') ? __('def.spoiler') : 'Spoiler';
        } catch (\Throwable) {
            return 'Spoiler';
        }
    }

    /**
     * "Name" or "Name | link"; the link is kept only when it is http(s) or site-relative.
     *
     * @return list<array<string, mixed>>
     */
    private static function author(string $title): array
    {
        [$name, $link] = array_map(trim(...), explode('|', $title, 2)) + [1 => ''];
        if ($name === '') {
            return [];
        }

        $safe = preg_match('#\A(?:https?://|/(?!/))[^\s<>"\'\\\\]*\z#i', $link) === 1;

        return [[
            'name' => 'p',
            'attributes' => ['class' => 'md-quote__author'],
            'elements' => [
                $safe
                    ? ['name' => 'a', 'attributes' => ['href' => $link], 'text' => $name]
                    : ['name' => 'span', 'text' => $name],
            ],
        ]];
    }
}
