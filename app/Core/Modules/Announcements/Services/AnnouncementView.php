<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Announcements\Services;

/**
 * Snapshot → what the bar / pop-up views print, in the request language.
 * The admin preview renders the same views through this, so it cannot drift
 * from the site.
 */
final class AnnouncementView
{
    /** @return array<string, mixed> */
    public static function present(AnnouncementSnapshot $a, ?int $now = null, string $sample = ''): array
    {
        $now ??= time();
        $buttons = array_values(array_filter([
            self::button($a->buttonLabel, $a->buttonUrl, $a->buttonStyle, $a->buttonNewTab, $a->buttonIcon),
            self::button(
                $a->secondaryButtonLabel,
                $a->secondaryButtonUrl,
                $a->secondaryButtonStyle,
                $a->secondaryButtonNewTab,
                $a->secondaryButtonIcon,
            ),
        ]));
        $counting = $a->countdownAt !== null && $a->countdownAt > $now;
        $afterText = trim(transValue($a->afterText));
        $text = trim(transValue($a->text));

        return [
            'token' => $a->token(),
            'type' => $a->type,
            'style' => in_array($a->style, ['neutral', 'accent', 'warning', 'success'], true) ? $a->style : 'neutral',
            'title' => trim(transValue($a->title)),
            // Past zero with an "after" text: the server already prints it.
            'text' => $a->countdownAt !== null && !$counting && $afterText !== '' ? $afterText : ( $text ?: $sample ),
            'afterText' => $afterText,
            'buttons' => $buttons,
            'link' => $buttons === [] && AnnouncementRules::isLink($a->url) ? self::href((string) $a->url) : null,
            'icon' => AnnouncementRules::isIcon($a->icon) ? $a->icon : null,
            'image' => $a->image !== null && $a->image !== '' ? asset($a->image) : null,
            'countdownAt' => $counting ? $a->countdownAt : null,
            'countdown' => $counting ? self::countdown((int) $a->countdownAt - $now) : null,
            'endsAt' => $a->endsAt,
            'dismissible' => $a->dismissible,
            'scope' => $a->dismissScope,
            'trigger' => $a->trigger,
            'delay' => max(0, $a->delay),
            'frequency' => $a->frequency,
        ];
    }

    /** @return array{label: string, url: string, style: string, newTab: bool, icon: ?string}|null */
    private static function button(?string $label, ?string $url, string $style, bool $newTab, ?string $icon): ?array
    {
        $label = trim(transValue($label));
        $url = trim((string) $url);

        return (
            $label !== '' && AnnouncementRules::isLink($url)
                ? [
                    'label' => $label,
                    'url' => self::href($url),
                    'style' => in_array($style, AnnouncementRules::BUTTON_STYLES, true) ? $style : 'primary',
                    'newTab' => $newTab,
                    'icon' => AnnouncementRules::isIcon($icon) ? $icon : null,
                ]
                : null
        );
    }

    private static function href(string $url): string
    {
        return preg_match('#^https?://#i', $url) === 1 ? $url : (string) url($url);
    }

    public static function countdown(int $seconds): string
    {
        return __('announcements.countdown.in', [':time' => AnnouncementRules::countdown($seconds, self::units())]);
    }

    /** @return array{d: string, h: string, m: string, s: string} */
    public static function units(): array
    {
        return [
            'd' => __('announcements.countdown.d'),
            'h' => __('announcements.countdown.h'),
            'm' => __('announcements.countdown.m'),
            's' => __('announcements.countdown.s'),
        ];
    }
}
