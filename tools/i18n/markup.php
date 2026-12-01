<?php

declare(strict_types = 1);

const MARKUP_BUTTON = '/\{\{\s*([a-z_]+):((?:[^|{}\n]|\{\w+\})*)\|((?:[^\s{}<>"]|\{\w+\})+)\}\}/iu';

const MARKUP_TOKEN = '/(?<![\w:]):[a-z_][a-z0-9_]*|\{[^{}\s]+\}|%[a-z_]+%|%[sd]|<\/?[a-z][a-z0-9-]*|&[a-z]+;/i';

/**
 * Placeholders, tags and entities a translation must keep. A `{{name:Label|target}}` block is one token of its name
 * and target: the label is text and may be translated, a `{variable}` inside it may not.
 *
 * @return list<string> sorted, each once: plural forms repeat a token a different number of times per language
 */
function markupTokens(string $text): array
{
    $found = [];
    $rest = (string) preg_replace_callback(
        MARKUP_BUTTON,
        static function (array $m) use (&$found): string {
            $found[] = '{{' . $m[1] . ':|' . $m[3] . '}}';
            preg_match_all('/\{\w+\}/', $m[2], $variables);
            array_push($found, ...$variables[0]);

            return ' ';
        },
        $text,
    );
    preg_match_all(MARKUP_TOKEN, $rest, $m);
    $found = array_values(array_unique([...$found, ...$m[0]]));
    sort($found);

    return $found;
}

function keepsMarkup(string $english, string $translated): bool
{
    return markupTokens($english) === markupTokens($translated);
}
