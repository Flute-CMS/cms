<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Support;

use DateTimeImmutable;
use Flute\Admin\UI\Support\UrlSanitizer;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Announcements\Services\AnnouncementRules;
use Throwable;

/**
 * Input → announcement, shared by the admin form and the Flute AI capability.
 * Only keys present in the input change (partial updates); translatable
 * texts merge per language. Returns field => message, empty when valid.
 */
final class AnnouncementSaver
{
    public const TEXTS = [
        'title' => 'title',
        'text' => 'text',
        'after_text' => 'afterText',
        'button_label' => 'buttonLabel',
        'secondary_button_label' => 'secondaryButtonLabel',
    ];

    private const ENUMS = [
        'type' => ['type', ['bar', 'popup']],
        'style' => ['style', ['neutral', 'accent', 'warning', 'success']],
        'audience' => ['audience', ['all', 'guests', 'users', 'roles']],
        'pages_mode' => ['pagesMode', ['all', 'only', 'except']],
        'dismiss_scope' => ['dismissScope', ['browser', 'user']],
        'popup_trigger' => ['popupTrigger', ['load', 'delay', 'exit']],
        'frequency' => ['frequency', ['once', 'session', 'always']],
        'button_style' => ['buttonStyle', AnnouncementRules::BUTTON_STYLES],
        'secondary_button_style' => ['secondaryButtonStyle', AnnouncementRules::BUTTON_STYLES],
    ];

    private const DATES = ['starts_at' => 'startsAt', 'ends_at' => 'endsAt', 'countdown_at' => 'countdownAt'];

    private const FLAGS = [
        'dismissible' => 'dismissible',
        'button_new_tab' => 'buttonNewTab',
        'secondary_button_new_tab' => 'secondaryButtonNewTab',
    ];

    private const LINKS = ['button_url' => 'buttonUrl', 'secondary_button_url' => 'secondaryButtonUrl', 'url' => 'url'];

    private const ICONS = [
        'icon' => 'icon',
        'button_icon' => 'buttonIcon',
        'secondary_button_icon' => 'secondaryButtonIcon',
    ];

    /**
     * @param array<string, mixed> $in
     * @return array<string, string>
     */
    public static function fill(Announcement $a, array $in, ?string $locale = null): array
    {
        $errors = [];

        foreach (self::TEXTS as $key => $prop) {
            if (array_key_exists($key, $in)) {
                $value = $in[$key];
                $posted = is_array($value) || $locale === null ? $value : [$locale => $value];
                $encoded = LocaleText::encode(LocaleText::merge($a->{$prop}, $posted));
                $a->{$prop} = $prop === 'text' ? $encoded : ( $encoded === '' ? null : $encoded );
            }
        }

        foreach (self::ENUMS as $key => [$prop, $allowed]) {
            if (array_key_exists($key, $in) && in_array((string) $in[$key], $allowed, true)) {
                $a->{$prop} = (string) $in[$key];
            }
        }

        foreach (self::DATES as $key => $prop) {
            if (!array_key_exists($key, $in)) {
                continue;
            }
            $raw = trim((string) $in[$key]);
            $date = $raw === '' ? null : self::date($raw);
            if ($raw !== '' && $date === null) {
                $errors[$key] = __('admin-announcements.errors.date');
            }
            $a->{$prop} = $date;
        }

        if (array_key_exists('published', $in)) {
            $a->status = filter_var($in['published'], FILTER_VALIDATE_BOOLEAN) ? 'published' : 'draft';
        }
        foreach (self::FLAGS as $key => $prop) {
            if (array_key_exists($key, $in)) {
                $a->{$prop} = filter_var($in[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }
        foreach (self::LINKS as $key => $prop) {
            if (array_key_exists($key, $in)) {
                $url = trim((string) $in[$key]);
                $a->{$prop} = $url === '' ? null : mb_substr($url, 0, 255);
            }
        }
        foreach (self::ICONS as $key => $prop) {
            if (array_key_exists($key, $in)) {
                $icon = trim((string) $in[$key]);
                $a->{$prop} = $icon === '' ? null : $icon;
            }
        }
        if (array_key_exists('image', $in)) {
            $image = trim((string) $in['image']);
            $a->image = $image === '' ? null : mb_substr($image, 0, 255);
        }
        if (array_key_exists('roles', $in)) {
            $roles = is_array($in['roles']) ? $in['roles'] : explode(',', (string) $in['roles']);
            $a->roles = array_values(array_unique(array_filter(array_map(intval(...), $roles))));
        }
        if (array_key_exists('pages', $in) || array_key_exists('pages__present', $in)) {
            $pages = is_array($in['pages'] ?? null)
                ? implode("\n", array_map(strval(...), $in['pages']))
                : (string) ( $in['pages'] ?? '' );
            $a->pages = implode("\n", AnnouncementRules::patterns($pages)) ?: null;
        }
        if (array_key_exists('priority', $in)) {
            $a->priority = max(-100, min(100, (int) $in['priority']));
        }
        if (array_key_exists('popup_delay', $in)) {
            $a->popupDelay = max(0, min(600, (int) $in['popup_delay']));
        }

        return $errors + self::validate($a);
    }

    /** @return array<string, string> */
    public static function validate(Announcement $a): array
    {
        $errors = [];

        if (LocaleText::toMap($a->text) === []) {
            $errors['text'] = __('admin-announcements.errors.text');
        }
        foreach (self::LINKS as $key => $prop) {
            if ($a->{$prop} !== null && !AnnouncementRules::isLink($a->{$prop})) {
                $errors[$key] = __('admin-announcements.errors.url');
            }
        }
        foreach (self::ICONS as $key => $prop) {
            if ($a->{$prop} !== null && !AnnouncementRules::isIcon($a->{$prop})) {
                $errors[$key] = __('admin-announcements.errors.icon');
            }
        }
        if ($a->image !== null && !UrlSanitizer::isSafe($a->image)) {
            $a->image = null;
        }
        if ($a->startsAt !== null && $a->endsAt !== null && $a->endsAt <= $a->startsAt) {
            $errors['ends_at'] = __('admin-announcements.errors.range');
        }
        if ($a->audience === 'roles' && ( $a->roles ?? [] ) === []) {
            $errors['roles'] = __('admin-announcements.errors.roles');
        }
        if ($a->pagesMode !== 'all' && trim((string) $a->pages) === '') {
            $errors['pages'] = __('admin-announcements.errors.pages');
        }

        return $errors;
    }

    /** Site time zone; the form's `Y-m-d H:i`, or anything strtotime reads (ISO from the AI). */
    private static function date(string $raw): ?DateTimeImmutable
    {
        try {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $raw) ?: new DateTimeImmutable($raw);
        } catch (Throwable) {
            return null;
        }

        return $date;
    }
}
