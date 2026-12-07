<?php

declare(strict_types = 1);

namespace Flute\Core\Mail;

use Flute\Core\Database\Entities\EmailTemplate;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Modules\Studio\Skin\Contrast;
use Flute\Core\Support\UrlSupport;
use Throwable;

/**
 * Turns an e-mail template (stored override or code default) plus data into the final subject, HTML and plain text.
 * Order: {{button:Label|url}} blocks are pulled out, {variables} substituted as escaped text, the HTML allow-list
 * sanitized, then the buttons put back as table buttons and the result wrapped in the layout.
 */
final class EmailRenderer
{
    public const LAYOUT_DEFAULTS = [
        'logo' => '',
        'accent' => '#fb691e',
        'background' => '#f4f5f7',
        'surface' => '#ffffff',
        'text' => '#1f2328',
        'font' => 'system',
        'button_radius' => 'rounded',
        'footer' => '',
        'socials' => true,
        'dark_mode' => true,
    ];

    public const FONTS = [
        'system' => "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif",
        'arial' => 'Arial, Helvetica, sans-serif',
        'helvetica' => "'Helvetica Neue', Helvetica, Arial, sans-serif",
        'verdana' => 'Verdana, Geneva, sans-serif',
        'tahoma' => 'Tahoma, Geneva, sans-serif',
        'trebuchet' => "'Trebuchet MS', Helvetica, sans-serif",
        'georgia' => "Georgia, 'Times New Roman', serif",
    ];

    public const RADII = ['square' => '0', 'rounded' => '8px', 'pill' => '999px'];

    public const BUTTON = '/\{\{\s*button:((?:[^|{}\n]|\{\w+\})*)\|((?:[^\s{}<>"]|\{\w+\})+)\}\}/u';

    private const TOKEN = 'FLUTEMAILBTN%dEND';

    public function __construct(
        private readonly EmailTemplateCatalog $catalog = new EmailTemplateCatalog(),
        private readonly EmailHtmlSanitizer $sanitizer = new EmailHtmlSanitizer(),
    ) {
    }

    public function catalog(): EmailTemplateCatalog
    {
        return $this->catalog;
    }

    /** @return list<string> */
    public function locales(): array
    {
        $available = array_values(array_filter((array) config('lang.available', []), 'is_string'));

        return $available !== [] ? $available : [$this->defaultLocale()];
    }

    public function defaultLocale(): string
    {
        return (string) config('lang.locale', 'en');
    }

    /**
     * No locale → the site default, never the request's: mail goes to a recipient,
     * so senders pass `User::$locale` and the admin's UI locale must not leak in.
     */
    public function resolveLocale(?string $locale): string
    {
        $locale ??= $this->defaultLocale();

        return in_array($locale, $this->locales(), true) ? $locale : $this->defaultLocale();
    }

    /**
     * The stored override for this locale, else the code default for this
     * locale. Never borrows another locale's override: a Russian edit must not
     * leak into English mail.
     *
     * @return array{subject: string, preheader: string, body: string, custom: bool}
     */
    public function content(string $key, string $locale): array
    {
        $row = $this->override($key, $locale);

        if ($row !== null) {
            return [
                'subject' => $row->subject,
                'preheader' => (string) $row->preheader,
                'body' => $row->body,
                'custom' => true,
            ];
        }

        $default = $this->catalog->defaults($key, $locale);
        $default['custom'] = false;

        return $default;
    }

    public function override(string $key, string $locale): ?EmailTemplate
    {
        try {
            return EmailTemplate::findOne(['templateKey' => $key, 'locale' => $locale]);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array{subject?: string, preheader?: string, body?: string}|null $draft unsaved editor content
     * @param array<string, mixed> $layout unsaved layout values over the stored ones
     * @return array{subject: string, html: string, text: string}
     */
    public function render(
        string $key,
        array $data = [],
        ?string $locale = null,
        ?array $draft = null,
        bool $forceDark = false,
        array $layout = [],
    ): array {
        $locale = $this->resolveLocale($locale);
        $content = $draft ?? $this->content($key, $locale);

        return $this->compose(
            (string) ( $content['subject'] ?? '' ),
            (string) ( $content['preheader'] ?? '' ),
            (string) ( $content['body'] ?? '' ),
            $data,
            $locale,
            $forceDark,
            $layout,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $layout unsaved layout values over the stored ones
     * @return array{subject: string, html: string, text: string}
     */
    public function compose(
        string $subject,
        string $preheader,
        string $body,
        array $data,
        ?string $locale = null,
        bool $forceDark = false,
        array $layout = [],
    ): array {
        $locale = $this->resolveLocale($locale);
        $data = $this->stringify($data) + $this->globals($locale);
        $layout = $this->layout($layout);

        $buttons = [];
        $body = (string) preg_replace_callback(
            self::BUTTON,
            static function (array $m) use (&$buttons): string {
                $buttons[] = ['label' => trim($m[1]), 'url' => $m[2]];

                return sprintf(self::TOKEN, count($buttons) - 1);
            },
            $body,
        );

        if (EmailDocument::isDocument($body)) {
            return $this->composeDocument($subject, $body, $buttons, $data, $layout);
        }

        if (!preg_match('/<[a-z][^>]*>/i', $body)) {
            $body = '<p>' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>';
        }

        $body = $this->sanitizer->clean($this->fill($body, $data, true), $this->tagStyles($layout));
        $text = $this->toText($body, $buttons, $data);
        $html = $this->injectButtons($body, $buttons, $data, $layout);

        $subject = trim((string) preg_replace('/\s+/u', ' ', $this->fill($subject, $data, false)));
        $footerText = $this->fill(
            $layout['footer'] !== '' ? $layout['footer'] : $this->defaultFooter($locale),
            $data
            + [
                'unsubscribe_url' => (string) url('/profile/settings?tab=notifications'),
            ],
            false,
        );

        $document = template()
            ->getBlade()
            ->file(__DIR__ . '/Resources/views/layout.blade.php', [
                'l' => $layout,
                'locale' => $locale,
                'subject' => $subject,
                'preheader' => trim($this->fill($preheader, $data, false)),
                'content' => $html,
                'footer' => $this->linkify($footerText, $layout['accent']),
                'siteName' => $data['site_name'],
                'siteUrl' => $data['site_url'],
                'logoUrl' => $this->logoUrl($layout['logo']),
                'socials' => $layout['socials'] ? $this->socials($locale) : [],
                'forceDark' => $forceDark,
            ])
            ->render();

        return [
            'subject' => $subject,
            'html' => $document,
            'text' => trim($text . "\n\n--\n" . $footerText),
        ];
    }

    /**
     * Editor feedback. `error` blocks a save, `warning` does not.
     *
     * @param array{subject?: string, preheader?: string, body?: string} $draft
     * @return list<array{level: string, code: string, names?: list<string>}>
     */
    public function problems(string $key, array $draft): array
    {
        $problems = [];
        $subject = trim((string) ( $draft['subject'] ?? '' ));
        $body = (string) ( $draft['body'] ?? '' );

        if ($subject === '') {
            $problems[] = ['level' => 'error', 'code' => 'subject_required'];
        }

        $withoutButtons = (string) preg_replace(self::BUTTON, '', $body);
        if (str_contains($withoutButtons, '{{') || preg_match('/button:/iu', $withoutButtons)) {
            $problems[] = ['level' => 'warning', 'code' => 'broken_button'];
        }

        $known = array_keys($this->catalog->find($key)['variables'] ?? []);
        preg_match_all('/\{(\w+)\}/u', $subject . ' ' . ( $draft['preheader'] ?? '' ) . ' ' . $body, $m);
        $unknown = array_values(array_unique(array_diff($m[1], $known)));
        if ($unknown !== []) {
            $problems[] = ['level' => 'warning', 'code' => 'unknown_variables', 'names' => $unknown];
        }

        return $problems;
    }

    /**
     * Global layout: stored values over defaults, each one validated so a hand-
     * edited config cannot smuggle CSS into a style attribute.
     *
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    public function layout(array $override = []): array
    {
        $stored = array_replace((array) config('mail.layout', []), $override);
        $l = array_replace(self::LAYOUT_DEFAULTS, array_intersect_key($stored, self::LAYOUT_DEFAULTS));

        foreach (['accent', 'background', 'surface', 'text'] as $color) {
            if (!is_string($l[$color]) || !preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $l[$color])) {
                $l[$color] = self::LAYOUT_DEFAULTS[$color];
            }
        }

        $l['font'] = isset(self::FONTS[$l['font']]) ? $l['font'] : 'system';
        $l['font_stack'] = self::FONTS[$l['font']];
        $l['button_radius'] = isset(self::RADII[$l['button_radius']]) ? $l['button_radius'] : 'rounded';
        $l['radius'] = self::RADII[$l['button_radius']];
        $l['logo'] = is_string($l['logo']) ? trim($l['logo']) : '';
        $l['footer'] = is_string($l['footer']) ? trim($l['footer']) : '';
        $l['socials'] = filter_var($l['socials'], FILTER_VALIDATE_BOOLEAN);
        $l['dark_mode'] = filter_var($l['dark_mode'], FILTER_VALIDATE_BOOLEAN);

        return $l;
    }

    /**
     * Replace {name} placeholders. $html = true escapes values for markup;
     * unknown placeholders stay visible so a typo is noticed in the preview.
     *
     * @param array<string, string> $data
     */
    public function fill(string $template, array $data, bool $html): string
    {
        return (string) preg_replace_callback(
            '/\{(\w+)\}/u',
            static function (array $m) use ($data, $html): string {
                if (!array_key_exists($m[1], $data)) {
                    return $m[0];
                }

                return $html ? htmlspecialchars($data[$m[1]], ENT_QUOTES, 'UTF-8') : $data[$m[1]];
            },
            $template,
        );
    }

    /**
     * A button link: URL variables go in as-is, any other variable is
     * percent-encoded, and the result must still be a safe scheme.
     *
     * @param array<string, string> $data
     */
    public function buttonUrl(string $template, array $data): ?string
    {
        $url = (string) preg_replace_callback(
            '/\{(\w+)\}/u',
            static function (array $m) use ($data): string {
                if (!array_key_exists($m[1], $data)) {
                    return '';
                }

                return EmailTemplateCatalog::isUrlVariable($m[1]) ? $data[$m[1]] : rawurlencode($data[$m[1]]);
            },
            $template,
        );

        if (!EmailHtmlSanitizer::isSafeUrl($url) || str_starts_with($url, '#')) {
            return null;
        }

        return str_starts_with($url, '/') ? (string) url($url) : $url;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function stringify(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value) || $value instanceof \Stringable) {
                $out[(string) $key] = (string) $value;
            }
        }

        return $out;
    }

    /** @return array{site_name: string, site_url: string} */
    private function globals(string $locale): array
    {
        return [
            'site_name' => transConfig('app.name', $locale),
            'site_url' => rtrim((string) url('/'), '/'),
        ];
    }

    /**
     * @param array<string, mixed> $l
     * @return array<string, string>
     */
    private function tagStyles(array $l): array
    {
        $heading = 'margin:0 0 16px;font-weight:700;line-height:1.3;';

        return [
            'p' => 'margin:0 0 16px;',
            'h1' => $heading . 'font-size:24px;',
            'h2' => $heading . 'font-size:20px;',
            'h3' => $heading . 'font-size:17px;',
            'h4' => $heading . 'font-size:15px;',
            'a' => 'color:' . $l['accent'] . ';text-decoration:underline;',
            'ul' => 'margin:0 0 16px;padding-left:24px;',
            'ol' => 'margin:0 0 16px;padding-left:24px;',
            'li' => 'margin:0 0 6px;',
            'blockquote' => 'margin:0 0 16px;padding:8px 16px;border-left:3px solid #d0d5dd;',
            'hr' => 'border:0;border-top:1px solid #e4e7ec;margin:24px 0;',
            'img' => 'max-width:100%;height:auto;border:0;',
            'code' => 'font-family:Menlo,Consolas,monospace;font-size:13px;',
            'pre' =>
                'margin:0 0 16px;padding:12px;border-radius:6px;background-color:#f2f4f7;color:#1f2328;'
                    . 'font-family:Menlo,Consolas,monospace;font-size:13px;white-space:pre-wrap;',
            'table' => 'border-collapse:collapse;margin:0 0 16px;',
            'td' => 'padding:6px 10px;border:1px solid #e4e7ec;',
            'th' => 'padding:6px 10px;border:1px solid #e4e7ec;text-align:left;',
        ];
    }

    /**
     * A full-document body: variables filled (escaped), {{button}} blocks
     * expanded, active content stripped — no layout, no fragment allow-list.
     * The admin preview renders it in a script-less sandbox either way.
     *
     * @param list<array{label: string, url: string}> $buttons
     * @param array<string, string> $data
     * @param array<string, mixed> $layout
     * @return array{subject: string, html: string, text: string}
     */
    private function composeDocument(string $subject, string $body, array $buttons, array $data, array $layout): array
    {
        $data += ['unsubscribe_url' => (string) url('/profile/settings?tab=notifications')];
        $html = EmailDocument::stripActive($this->fill($body, $data, true));
        $inner = preg_match('~<body\b[^>]*>(.*)</body>~is', $html, $m) === 1 ? $m[1] : $html;
        $inner = (string) preg_replace('~<(style|head|title)\b.*?</\1\s*>~is', '', $inner);

        return [
            'subject' => trim((string) preg_replace('/\s+/u', ' ', $this->fill($subject, $data, false))),
            'html' => $this->injectButtons($html, $buttons, $data, $layout),
            'text' => $this->toText($inner, $buttons, $data),
        ];
    }

    /**
     * @param list<array{label: string, url: string}> $buttons
     * @param array<string, string> $data
     * @param array<string, mixed> $l
     */
    private function injectButtons(string $html, array $buttons, array $data, array $l): string
    {
        foreach ($buttons as $i => $button) {
            $count = 0;
            $token = sprintf(self::TOKEN, $i);
            $url = $this->buttonUrl($button['url'], $data);
            $markup = $url === null
                ? ''
                : template()
                    ->getBlade()
                    ->file(__DIR__ . '/Resources/views/button.blade.php', [
                        'label' => $this->fill($button['label'], $data, false),
                        'url' => $url,
                        'accent' => $l['accent'],
                        'color' => Contrast::inkOn((string) $l['accent']),
                        'radius' => $l['radius'],
                        'font' => $l['font_stack'],
                    ])
                    ->render();

            $html = (string) preg_replace('~<p\b[^>]*>\s*' . $token . '\s*</p>~', $markup, $html, 1, $count);
            if ($count === 0) {
                $html = str_replace($token, $markup, $html);
            }
        }

        return $html;
    }

    /**
     * @param list<array{label: string, url: string}> $buttons
     * @param array<string, string> $data
     */
    private function toText(string $html, array $buttons, array $data): string
    {
        foreach ($buttons as $i => $button) {
            $url = $this->buttonUrl($button['url'], $data);
            $label = $this->fill($button['label'], $data, false);
            $html = str_replace(
                sprintf(self::TOKEN, $i),
                htmlspecialchars($url === null ? $label : $label . ': ' . $url),
                $html,
            );
        }

        $html = (string) preg_replace_callback(
            '~<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>~is',
            static function (array $m): string {
                $href = html_entity_decode($m[1]);
                $label = trim(strip_tags($m[2]));

                return $label === '' || $label === $href ? $m[1] : $m[2] . ' (' . $m[1] . ')';
            },
            $html,
        );

        $html = (string) preg_replace('~<br\s*/?>~i', "\n", $html);
        $html = (string) preg_replace('~<li\b[^>]*>~i', '- ', $html);
        $html = (string) preg_replace(
            '~</(p|h[1-6]|li|tr|blockquote|pre|ul|ol|table|div)>|<hr\b[^>]*>~i',
            "\n\n",
            $html,
        );
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = implode("\n", array_map('trim', explode("\n", $text)));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private function linkify(string $text, string $accent): string
    {
        $escaped = nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));

        return (string) preg_replace(
            '~https?://[^\s<]+~',
            '<a href="$0" target="_blank" style="color:' . $accent . ';text-decoration:underline;">$0</a>',
            $escaped,
        );
    }

    private function defaultFooter(string $locale): string
    {
        return __('notification-templates.email.footer', [], $locale);
    }

    /**
     * Gmail and Outlook do not render SVG, so an SVG logo falls back to the
     * site name as text.
     */
    private function logoUrl(string $override): ?string
    {
        $logo = $override !== '' ? $override : (string) config('app.logo');

        if ($logo === '' || str_ends_with(strtolower((string) parse_url($logo, PHP_URL_PATH)), '.svg')) {
            return null;
        }

        if (!preg_match('~^https?://~i', $logo)) {
            $logo = (string) url('/' . ltrim($logo, '/'));
        }

        return EmailHtmlSanitizer::isSafeUrl($logo, true) ? $logo : null;
    }

    /**
     * Footer social links in the recipient's language: a name is stored as a
     * {"en":…,"ru":…} map and must never reach the message raw.
     *
     * @param iterable<FooterSocial> $socials
     * @return list<array{name: string, url: string}>
     */
    public static function socialLinks(iterable $socials, string $locale): array
    {
        $out = [];
        foreach ($socials as $social) {
            $link = trim((string) $social->url);
            if (!UrlSupport::isLink($link) || str_starts_with($link, '#')) {
                continue;
            }

            // A mail client has no site to resolve against: a site path gets the site address, `//host` a scheme.
            $href = UrlSupport::external($link) ?? (string) url($link);
            $href = str_starts_with($href, '//') ? 'https:' . $href : $href;

            if (EmailHtmlSanitizer::isSafeUrl($href)) {
                $out[] = ['name' => transValue($social->name, $locale), 'url' => $href];
            }
        }

        return $out;
    }

    /** @return list<array{name: string, url: string}> */
    private function socials(string $locale): array
    {
        try {
            return self::socialLinks(
                FooterSocial::query()->orderBy('position', 'ASC')->orderBy('id', 'ASC')->fetchAll(),
                $locale,
            );
        } catch (Throwable) {
            return [];
        }
    }
}
