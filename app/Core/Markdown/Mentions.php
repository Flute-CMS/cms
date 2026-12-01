<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use Cycle\Database\Injection\Parameter;
use DOMDocument;
use DOMText;
use DOMXPath;
use Flute\Core\Database\Entities\User;
use Illuminate\Support\HtmlString;

final class Mentions
{
    private const PATTERN = '/(?<![\w@])@([A-Za-z0-9_.-]{2,32})/u';

    /** @var array<string, true> */
    private static array $notices = [];

    /** The bell marks these templates `mention` and plays the person's mention sound. */
    public static function notifiedBy(string ...$templateKeys): void
    {
        foreach ($templateKeys as $key) {
            self::$notices[$key] = true;
        }
    }

    public static function isNotice(mixed $templateKey): bool
    {
        return is_string($templateKey) && isset(self::$notices[$templateKey]);
    }

    /** @return list<string> distinct logins in the order they appear, at most `$max` */
    public static function extract(int $max, ?string ...$texts): array
    {
        $found = [];
        foreach ($texts as $text) {
            if ($text !== null && preg_match_all(self::PATTERN, $text, $m) > 0) {
                foreach ($m[1] as $login) {
                    $login = rtrim($login, '.-');
                    $found[mb_strtolower($login)] ??= $login;
                }
            }
        }

        return array_slice(array_values($found), 0, max(0, $max));
    }

    /**
     * @param list<string> $logins
     * @return array<string, User> lower-cased login => account
     */
    public static function users(array $logins): array
    {
        if ($logins === []) {
            return [];
        }
        $users = [];
        foreach (User::query()->where('login', 'IN', new Parameter($logins))->fetchAll() as $user) {
            if ($user instanceof User) {
                $users[mb_strtolower((string) $user->login)] = $user;
            }
        }

        return $users;
    }

    /**
     * @param array<string, User> $users from {@see users()}, read once for a whole list
     */
    public static function plain(?string $text, array $users = []): HtmlString
    {
        $html = (string) preg_replace_callback(
            self::PATTERN,
            static function (array $m) use ($users): string {
                $login = rtrim($m[1], '.-');
                $user = $users[mb_strtolower($login)] ?? null;
                if ($user === null) {
                    return $m[0];
                }

                return (
                    '<a class="mention" href="'
                    . e((string) url(route('profile.show', ['id' => $user->getUrl()])))
                    . '">@'
                    . e((string) $user->login)
                    . '</a>'
                    . substr($m[1], strlen($login))
                );
            },
            e((string) $text),
        );

        return new HtmlString(nl2br($html, false));
    }

    /**
     * `$html` must already be sanitized (`markdown()->parse($text, true)`); code, pre and links keep their `@`.
     *
     * @param array<string, User> $users from {@see users()}, read once for a whole list
     */
    public static function linked(string $html, array $users): string
    {
        if ($users === [] || !str_contains($html, '@')) {
            return $html;
        }
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="__mentions_root__">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $dom->getElementById('__mentions_root__');
        if ($root === null) {
            return $html;
        }

        $texts = [];
        foreach (( new DOMXPath($dom) )->query('.//text()[not(ancestor::a or ancestor::code or ancestor::pre)]', $root)
            ?: [] as $node) {
            if ($node instanceof DOMText && str_contains($node->data, '@')) {
                $texts[] = $node;
            }
        }
        foreach ($texts as $node) {
            $parts = preg_split(self::PATTERN, $node->data, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$node->data];
            if (count($parts) === 1) {
                continue;
            }
            $fragment = $dom->createDocumentFragment();
            foreach ($parts as $i => $part) {
                $user = ( $i % 2 ) === 1 ? $users[mb_strtolower(rtrim($part, '.-'))] ?? null : null;
                if (( $i % 2 ) === 0) {
                    $fragment->appendChild($dom->createTextNode($part));
                } elseif ($user === null) {
                    $fragment->appendChild($dom->createTextNode('@' . $part));
                } else {
                    $login = rtrim($part, '.-');
                    $link = $dom->createElement('a');
                    $link->setAttribute('class', 'mention');
                    $link->setAttribute('href', (string) url(route('profile.show', ['id' => $user->getUrl()])));
                    $link->appendChild($dom->createTextNode('@' . (string) $user->login));
                    $fragment->appendChild($link);
                    $fragment->appendChild($dom->createTextNode(substr($part, strlen($login))));
                }
            }
            $node->parentNode?->replaceChild($fragment, $node);
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }
}
