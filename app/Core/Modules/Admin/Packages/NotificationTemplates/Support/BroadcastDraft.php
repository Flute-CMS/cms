<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

/**
 * The wizard's answers, kept in the session; the final send reads what the admin reviewed, not a re-posted form.
 *
 * ponytail: one draft per session — two broadcast tabs share it; key it by a
 * URL token if that ever matters.
 *
 * @phpstan-type Draft array{target?: string, roles?: list<int>, users?: list<int>, title?: string,
 *     content?: string, icon?: string, url?: string|null, channels?: list<string>}
 */
final class BroadcastDraft
{
    private const KEY = 'admin.notifications.broadcast';

    /** @return array<string, mixed> */
    public static function get(): array
    {
        $draft = session()->get(self::KEY, []);

        return is_array($draft) ? $draft : [];
    }

    /** @param array<string, mixed> $values */
    public static function merge(array $values): void
    {
        session()->set(self::KEY, array_merge(self::get(), $values));
    }

    public static function clear(): void
    {
        session()->remove(self::KEY);
    }

    /**
     * Relative path or http(s) URL; null = none, false = rejected.
     */
    public static function normalizeUrl(mixed $url): string|false|null
    {
        if (!is_scalar($url)) {
            return null;
        }

        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (
            is_string($scheme)
            && in_array(strtolower($scheme), ['http', 'https'], true)
            && filter_var($url, FILTER_VALIDATE_URL)
        ) {
            return $url;
        }

        return false;
    }

    /**
     * Channels the site can actually deliver through right now.
     *
     * @return array<string, array{name: string, icon: string}>
     */
    public static function availableChannels(): array
    {
        $available = [];
        foreach (app(NotificationTemplateService::class)->getChannels() as $key => $meta) {
            if (empty($meta['enabled']) && $key !== 'inapp') {
                continue;
            }
            $available[(string) $key] = [
                'name' => (string) ( $meta['name'] ?? $key ),
                'icon' => (string) ( $meta['icon'] ?? 'sl.linear.bell' ),
            ];
        }

        return $available;
    }
}
