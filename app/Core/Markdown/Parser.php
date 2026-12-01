<?php

declare(strict_types = 1);

namespace Flute\Core\Markdown;

use Flute\Core\Storage\PublicFiles;
use Parsedown;

class Parser
{
    protected Parsedown $converter;

    /** False while a text is parsed with `remoteImages: false`. */
    private bool $remoteImages = true;

    public function __construct()
    {
        $this->converter = new Containers();
        $this->converter->setBreaksEnabled(false);
    }

    /**
     * @param string $markdown Markdown text to parse
     * @param bool $safe Whether to enable safe mode
     * @param bool $setMarkupEscaped Whether to set the markup escaped
     * @param bool $remoteImages false leaves a picture from another host as a link, see parse()
     *
     * @return string Parsed html
     */
    public function parseMarkdown(
        string $markdown,
        bool $safe = true,
        bool $setMarkupEscaped = true,
        bool $remoteImages = true,
    ): string {
        if (!$remoteImages && $this->remoteImages) {
            $this->remoteImages = false;

            try {
                return $this->parseMarkdown($markdown, $safe, $setMarkupEscaped);
            } finally {
                $this->remoteImages = true;
            }
        }

        $markdown = $this->replaceTranslations($markdown);

        $breakPlaceholder = "\x00MD_BREAK_" . bin2hex(random_bytes(4)) . "\x00";
        $markdown = preg_replace('/\n{3,}/', "\n" . $breakPlaceholder . "\n", $markdown);

        $this->converter->setSafeMode($safe)->setMarkupEscaped($setMarkupEscaped)->setBreaksEnabled(false);

        $html = $this->converter->text($markdown);
        $html = str_replace($breakPlaceholder, '<br><br>', $html);

        return $this->finish(self::figures($html), $safe);
    }

    /**
     * An image that stands alone in its paragraph and has a title becomes a figure with
     * that title as the caption: `![alt](url "caption")`. The converter has already escaped
     * every attribute value, so the caption is moved as it is.
     */
    private static function figures(string $html): string
    {
        return (string) preg_replace(
            '#<p><img ([^>]*?) title="([^"]+)"([^>]*?)\s*/?></p>#',
            '<figure class="md-figure"><img $1$3><figcaption>$2</figcaption></figure>',
            $html,
        );
    }

    /**
     * Detect whether content is HTML rather than Markdown: markup opens with a tag.
     * A tag inside Markdown is typed text and stays text.
     */
    public function isHtml(string $content): bool
    {
        return (bool) preg_match('/^\s*<(?:[a-z][a-z0-9]*\b|!--)/i', $content);
    }

    /**
     * @param bool $remoteImages false for a text other people will read (a ticket, a report, a comment):
     *                           an image on a foreign host tells that host who opened the page and when,
     *                           so it is left as a link to click. Images of this site, relative ones and
     *                           inline `data:` stay pictures. Works with `$safe` only.
     */
    public function parse(
        string $content,
        bool $safe = true,
        bool $setMarkupEscaped = true,
        bool $remoteImages = true,
    ): string {
        $this->remoteImages = $remoteImages;

        try {
            if ($this->isHtml($content)) {
                return $this->finish($this->replaceTranslations($content), $safe);
            }

            return $this->parseMarkdown($content, $safe, $setMarkupEscaped);
        } finally {
            $this->remoteImages = true;
        }
    }

    private function finish(string $html, bool $safe): string
    {
        $html = self::uploads($html, false);

        return self::uploads($safe ? $this->sanitizeHtml($html) : $html, true);
    }

    private static function uploads(string $html, bool $absolute): string
    {
        return (string) preg_replace_callback(
            '/\b(src|href)=(["\'])([^"\']*)\2/i',
            static function (array $m) use ($absolute): string {
                $src = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5);
                $path = ( $absolute ? function_exists('url') : str_contains($src, '://') )
                    ? PublicFiles::relative($src)
                    : null;
                if ($path === null) {
                    return $m[0];
                }
                $value = $absolute ? (string) url($path) : $path;

                return $m[1] . '=' . $m[2] . htmlspecialchars($value, ENT_QUOTES) . $m[2];
            },
            $html,
        );
    }

    protected function replaceTranslations(string $content): string
    {
        // No htmlspecialchars here: the sanitizers escape, and escaping twice double-encodes (&amp;lt;).
        $content = preg_replace_callback(
            '/\{\{\s*__\([\'\"]([^\'\"]+)[\'\"]\)\s*\}\}/',
            static fn($m) => __($m[1]),
            $content,
        );

        return preg_replace_callback('/\[\[trans:([a-zA-Z0-9_.-]+)]]/', static fn($m) => __($m[1]), $content);
    }

    protected function sanitizeHtml(string $html): string
    {
        return ( new HtmlSanitizer($this->remoteImages) )->sanitize($html);
    }
}
