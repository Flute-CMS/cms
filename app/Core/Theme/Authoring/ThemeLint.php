<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

use Flute\Core\Theme\ThemeTranslations;

/**
 * What a generated theme may contain: presentation only. Views run PHP for every visitor,
 * so the rules are about what the code can reach, not about style.
 */
final class ThemeLint
{
    private const REMOTE_STYLE = 'loads from another site — name the family in theme.json "fonts" (the site stores the files) or use one of the site\'s own fonts';

    private const EXTENSIONS = [
        'json',
        'php',
        'scss',
        'css',
        'js',
        'svg',
        'png',
        'jpg',
        'jpeg',
        'webp',
        'gif',
        'woff2',
    ];

    /** PHP that reads or writes the box, runs commands or talks to the network. */
    private const DANGEROUS_PHP =
        '/(?<![\w$>:@])(eval|assert|create_function|file_[a-z_]+|fopen|fwrite|fputs|readfile|unlink|rename|'
            . 'mkdir|rmdir|copy|touch|chmod|glob|scandir|opendir|include|require|include_once|require_once|exec|shell_exec|'
            . 'system|passthru|proc_open|popen|pcntl_exec|curl_[a-z_]+|fsockopen|pfsockopen|stream_socket_[a-z_]+|'
            . 'socket_[a-z_]+|mail|call_user_func(?:_array)?|db|dbal|config_set|putenv|ini_set|unserialize)\s*\(/i';

    /** Language constructs that run code from somewhere else or stop the page; refused with or without brackets. */
    private const CONSTRUCTS = [
        T_INCLUDE,
        T_INCLUDE_ONCE,
        T_REQUIRE,
        T_REQUIRE_ONCE,
        T_EVAL,
        T_HALT_COMPILER,
        T_EXIT,
    ];

    private const DANGEROUS_JS =
        '/\b(eval|Function|fetch|XMLHttpRequest|WebSocket|EventSource|importScripts)\s*\(|'
            . 'new\s+(Function|WebSocket|EventSource|XMLHttpRequest)\b|document\.cookie|navigator\.sendBeacon|\bimport\s*\(/';

    /** Request data inside a raw `{!! !!}` echo is stored/reflected XSS. */
    private const REQUEST_DATA =
        '/\b(request|input|old|cookie|session)\s*\(|\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)|'
            . '->(input|query|get|all|cookie|header)\s*\(|\$request\b/i';

    /**
     * @param string $root absolute theme folder
     * @return list<string> "relative/path: problem"; empty = clean
     */
    public static function check(string $root): array
    {
        $issues = [];
        $root = rtrim($root, '/');

        foreach (self::files($root) as $absolute) {
            $relative = substr($absolute, strlen($root) + 1);
            $source = (string) file_get_contents($absolute);

            foreach (self::issuesOf($relative, $source) as $issue) {
                $issues[] = "{$relative}: {$issue}";
            }
        }

        return $issues;
    }

    /**
     * @param bool $callLists false for a caller that holds view PHP to its own, stricter call list
     * @return list<string>
     */
    public static function issuesOf(string $relative, string $source, bool $callLists = true): array
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));

        if (!in_array($extension, self::EXTENSIONS, true)) {
            return ["files of type .{$extension} do not belong in a theme"];
        }

        if (!str_ends_with($relative, '.blade.php') && self::opensPhp($extension, $source)) {
            return ['a theme file that is not a view never holds a PHP open tag (<?php, <?=, <?)'];
        }

        return match (true) {
            str_ends_with($relative, '.blade.php') => self::blade($source, $callLists),
            $extension === 'php' => ['a theme holds no PHP classes or scripts — only Blade views (.blade.php)'],
            $extension === 'js' => self::js($source),
            $extension === 'scss' || $extension === 'css' => self::styles($source),
            $extension === 'json' && str_starts_with($relative, 'lang/') => ThemeTranslations::issues(
                $relative,
                $source,
            ),
            default => [],
        };
    }

    /** Text may hold `<?xml`; in a binary a bare `<?` turns up by chance, so only the full tags count there. */
    private static function opensPhp(string $extension, string $source): bool
    {
        return in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'woff2'], true)
            ? preg_match('/<\?(php|=)/i', $source) === 1
            : preg_match('/<\?(?!xml\b)/i', $source) === 1;
    }

    /** @return list<string> */
    private static function blade(string $source, bool $callLists): array
    {
        $issues = [];

        $rest = $source;
        $plain = true;

        foreach (ThemeLintSource::phpParts($source) as $part) {
            $plain = $plain && ThemeLintSource::assignments($part['code']) !== null;
            $rest = substr_replace($rest, str_repeat(' ', $part['length']), $part['offset'], $part['length']);
        }

        if (!$plain || preg_match('/@php\b|@endphp\b|<\?/i', $rest) === 1) {
            $issues[] = 'raw PHP (@php or <?php) is not allowed in a theme view beyond plain assignments (@php $name = <expression>; @endphp) — compute in {{ }} / @if / @foreach, or @include the standard view that does it';
        }

        if (preg_match('/@(inject|dd|dump|eval)\b/', $source) === 1) {
            $issues[] = '@inject/@dd/@dump are not allowed in a theme view';
        }

        // The PHP is judged as Blade compiles it, not as the source reads.
        [$tokens, $origin, $problems] = ThemeLintCompiler::tokens($source);
        array_push($issues, ...$problems, ...self::dangerous($tokens));

        foreach ($tokens as [$id, $text]) {
            if (in_array($id, self::CONSTRUCTS, true) || $text === '`') {
                $issues[] = 'include/require, eval, exit and backticks are not allowed in a theme view';

                break;
            }
        }

        if ($callLists) {
            array_push($issues, ...ThemeLintCalls::calls($tokens, $origin));
            $unclosed = ThemeLintSource::unclosedDirective($source);

            if ($unclosed !== null) {
                $issues[] = "the argument of @{$unclosed}( never closes";
            }
        }

        if ((int) preg_match_all('/\{!!(.*?)!!\}/s', $source, $raw) > 0) {
            foreach ($raw[1] as $expression) {
                if (preg_match(self::REQUEST_DATA, $expression) === 1) {
                    $issues[] = 'unescaped {!! ' . trim($expression) . ' !!} prints request data — use {{ }}';
                }
            }
        }

        foreach (self::urls($source, '/<script\b[^>]*\bsrc\s*=\s*["\']([^"\']+)/i') as $url) {
            $issues[] = "<script src=\"{$url}\"> loads code from another site — scripts must be files of this site";
        }

        foreach (self::urls($source, '/<link\b[^>]*\bhref\s*=\s*["\']([^"\']+)/i') as $url) {
            $issues[] = "<link href=\"{$url}\"> " . self::REMOTE_STYLE;
        }

        // Twice: the text outside Blade echoes, where url() can only be CSS, and every style block and attribute
        // whole, echoes included. A block the second pattern misses is still read by the first.
        preg_match_all(
            '/<style\b[^>]*>(.*?)(?:<\/style\s*>|\z)|\sstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/is',
            $source,
            $css,
        );
        array_push(
            $issues,
            ...array_values(array_unique([
                ...self::styles((string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', '', $source), inMarkup: true),
                ...self::styles(implode("\n", [...$css[1], ...$css[2], ...$css[3]])),
            ])),
        );

        if (preg_match('/<(iframe|object|embed)\b/i', $source, $m) === 1) {
            $issues[] = "<{$m[1]}> is not allowed in a theme view";
        }

        return [...$issues, ...self::policyIssues($source)];
    }

    /**
     * What the page's script policy refuses to run: a `<script>` without the nonce, an inline handler.
     *
     * @return list<string>
     */
    public static function policyIssues(string $source): array
    {
        $issues = [];

        preg_match_all('/<script\b([^>]*)>/i', $source, $tags);
        foreach ($tags[1] as $attributes) {
            if (
                preg_match('/\btype\s*=\s*["\']?(application\/(ld\+)?json|text\/(plain|template|html))/i', $attributes)
                    !== 1
                && preg_match('/@nonce\b|\bnonce\s*=/', $attributes) !== 1
            ) {
                $issues[] = '<script> without @nonce: the page\'s script policy does not run it';

                break;
            }
        }

        if (preg_match('/<[a-z][^<>]*?\s(on[a-z]+|hx-on[\w:-]*)\s*=/i', $source, $m) === 1) {
            $issues[] = "{$m[1]}= is inline code the script policy blocks — use a data attribute handled by a script";
        }

        return $issues;
    }

    /**
     * The raw PHP of a view as Blade takes it: `@php … @endphp` blocks first, then inline `@php(…)`.
     *
     * @return list<array{offset: int, length: int, code: string}>
     */
    public static function phpParts(string $source): array
    {
        return ThemeLintSource::phpParts($source);
    }

    /**
     * The statements of a raw PHP part when it is nothing but `$name = <expression>;` lines, else null.
     *
     * @return null|list<array{line: int, code: string}> line = 1-based inside the part
     */
    public static function assignments(string $code): ?array
    {
        return ThemeLintSource::assignments($code);
    }

    /** Offset of the bracket that closes the one at `$open`, quoted strings respected; null when it never closes. */
    public static function closing(string $text, int $open): ?int
    {
        return ThemeLintSource::closing($text, $open);
    }

    /**
     * @param list<array{0: ?int, 1: string}> $tokens
     * @return list<string>
     */
    private static function dangerous(array $tokens): array
    {
        foreach ($tokens as $i => [$id, $text]) {
            $prev = $tokens[$i - 1][0] ?? null;

            if (
                in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)
                && ( $tokens[$i + 1] ?? null ) === [null, '(']
                && !in_array(
                    $prev,
                    [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW],
                    true,
                )
                && preg_match(self::DANGEROUS_PHP, substr((string) strrchr('\\' . $text, '\\'), 1) . '(', $m) === 1
            ) {
                return ["calls {$m[1]}() — a theme view never touches files, the database, commands or the network"];
            }
        }

        return [];
    }

    /** @return list<string> */
    private static function js(string $source): array
    {
        return (
            preg_match(self::DANGEROUS_JS, $source, $m) === 1
                ? ['theme scripts are for presentation: no ' . trim($m[0], ' (') . ' (network, cookies, eval)']
                : []
        );
    }

    /**
     * Stylesheet text: any address of another site in it is refused, whatever construct carries it. With $inMarkup
     * the text is a view outside its style blocks, where a plain link is fine and only a CSS load is looked for.
     *
     * @return list<string>
     */
    private static function styles(string $source, bool $inMarkup = false): array
    {
        $patterns = $inMarkup
            ? [
                '#(?:\b(?:url|src)\(\s*["\']?|@import\s*(?:url\(\s*)?["\']?|image-set\(\s*["\'])\s*((?:https?:)?//[^"\')\s;]+)#i',
            ]
            : [
                '#(?<![a-z0-9+.-])([a-z][a-z0-9+.-]*://(?!www\.w3\.org/)[^\s"\')]+)#i',
                '#(?<=["\'(])\s*(//[^/\s"\')][^\s"\')]*)#',
            ];
        $found = [];

        foreach (self::cssForms($source) as $form) {
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $form, $m);
                array_push($found, ...$m[1]);
            }
        }

        return array_map(
            static fn(string $url): string => "{$url}: a stylesheet " . self::REMOTE_STYLE,
            array_values(array_unique($found)),
        );
    }

    /**
     * The text as written and as a browser may read it: entities and CSS escapes decoded, comments dropped, line
     * breaks inside an address removed. Each form is checked, so a trick that hides in one shows in another.
     *
     * @return list<string>
     */
    private static function cssForms(string $source): array
    {
        $decoded = (string) preg_replace_callback(
            '/\\\\([0-9a-fA-F]{1,6})\s?/',
            static fn(array $m): string => (string) mb_chr((int) hexdec($m[1])),
            html_entity_decode($source, ENT_QUOTES | ENT_HTML5),
        );
        $decoded = (string) preg_replace(['/\\\\\R/', '/\\\\(.)/s'], ['', '$1'], $decoded);
        $bare = (string) preg_replace('#/\*.*?\*/#s', '', $decoded);

        return array_map(static fn(string $form): string => str_replace(
            '\\',
            '/',
            $form,
        ), array_values(array_unique([$source, $decoded, $bare, (string) preg_replace('/[\t\r\n]/', '', $bare)])));
    }

    /**
     * @return list<string>
     */
    private static function urls(string $source, string $pattern): array
    {
        preg_match_all($pattern, $source, $m);

        return array_values(array_filter(
            array_map('strval', $m[1]),
            static fn(string $url): bool => (
                preg_match('#^(https?:)?//#i', str_replace('\\', '/', (string) preg_replace('/\s/', '', $url))) === 1
            ),
        ));
    }

    /** @return list<string> */
    private static function files(string $root): array
    {
        if (!is_dir($root)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $root,
            \FilesystemIterator::SKIP_DOTS,
        ));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && !$file->isLink()) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
