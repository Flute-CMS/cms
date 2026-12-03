<?php

declare(strict_types = 1);

namespace Flute\Core\Mail;

/**
 * Full-HTML e-mail bodies: a body that is a whole document (<!doctype html> or
 * <html>) is the admin's own design and goes out as written instead of inside
 * the global layout ({@see EmailRenderer::compose()}).
 */
final class EmailDocument
{
    private const SEED = 'FLUTESEEDBTN%dEND';

    public static function isDocument(string $body): bool
    {
        return preg_match('/^\s*(?:<!--.*?-->\s*)*(?:<!doctype\s+html|<html[\s>])/is', $body) === 1;
    }

    /**
     * Mail clients drop scripts anyway; this keeps a stored design from carrying
     * them (or handlers, frames, forms, refresh redirects, script URLs) at all.
     * The admin preview renders the result in a script-less sandbox on top.
     */
    public static function stripActive(string $html): string
    {
        $active = 'script|iframe|frame|frameset|object|embed|applet|form';
        $html = (string) preg_replace('~<(' . $active . ')\b[^>]*>.*?</\1\s*>~is', '', $html);
        $html = (string) preg_replace('~</?(?:' . $active . '|base)\b[^>]*>~i', '', $html);
        $html = (string) preg_replace('~<meta\b[^>]*http-equiv\s*=\s*["\']?\s*refresh[^>]*>~i', '', $html);
        $html = (string) preg_replace('~\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $html);

        return (string) preg_replace(
            '~\b(href|src|action|background)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data(?!:image/(?:png|gif|jpe?g|webp)))\s*:~i',
            '$1=$2#',
            $html,
        );
    }

    /**
     * The e-mail rendered in the current layout as one document with its
     * placeholders still in place ({name}, {{button:…}}) — the starting point
     * when an admin switches a template to full HTML, so the design comes
     * along instead of a blank page.
     *
     * @param array{subject?: string, preheader?: string, body?: string} $draft
     */
    public static function seed(EmailRenderer $renderer, string $key, string $locale, array $draft): string
    {
        $names = array_keys($renderer->catalog()->find($key)['variables'] ?? []);
        $names = array_values(array_unique(array_merge($names, ['site_name', 'site_url'])));
        $identity = array_combine($names, array_map(static fn(string $n): string => '{' . $n . '}', $names));

        $raw = [];
        $body = (string) preg_replace_callback(
            EmailRenderer::BUTTON,
            static function (array $m) use (&$raw): string {
                $raw[] = $m[0];

                return sprintf(self::SEED, count($raw) - 1);
            },
            (string) ( $draft['body'] ?? '' ),
        );

        $html = $renderer->compose(
            (string) ( $draft['subject'] ?? '' ),
            (string) ( $draft['preheader'] ?? '' ),
            $body,
            $identity,
            $locale,
        )['html'];

        foreach ($raw as $i => $button) {
            $html = str_replace(sprintf(self::SEED, $i), htmlspecialchars($button, ENT_NOQUOTES, 'UTF-8'), $html);
        }

        return $html;
    }
}
