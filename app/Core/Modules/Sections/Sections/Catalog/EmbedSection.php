<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\SectionContext;

/**
 * Video embed. An <iframe> is somebody else's code running on our origin, so the
 * host is whitelisted and the player URL is BUILT here from the parsed id —
 * never taken from author input as-is.
 */
final class EmbedSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.play-circle';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.embed';
    }

    public static function fields(): array
    {
        return [
            Field::link('url')->max(300),
            Field::text('title')->max(120),
            Field::select('ratio')->options(['16-9' => '16:9', '4-3' => '4:3', '1-1' => '1:1'])->default('16-9'),
        ];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::WIDTH, AxisSchema::RHYTHM, AxisSchema::RADIUS);
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        return ['src' => self::playerUrl((string) ( $settings['url'] ?? '' ))];
    }

    public static function placeholderData(array $settings): array
    {
        return ['src' => self::playerUrl((string) ( $settings['url'] ?? '' ))];
    }

    /** @return string empty = unsupported host, view renders a notice instead of an iframe */
    public static function playerUrl(string $url): string
    {
        $parts = parse_url($url);
        $host = strtolower((string) ( $parts['host'] ?? '' ));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        $path = (string) ( $parts['path'] ?? '' );
        parse_str((string) ( $parts['query'] ?? '' ), $query);

        $id = match ($host) {
            'youtube.com', 'm.youtube.com' => is_string($query['v'] ?? null)
                ? self::safeId($query['v'])
                : self::tail($path),
            'youtu.be' => self::tail($path),
            'vk.com', 'vkvideo.ru' => self::vk($query),
            'rutube.ru' => self::tail($path),
            'twitch.tv' => self::tail($path),
            default => '',
        };

        if ($id === '') {
            return '';
        }

        return match ($host) {
            'youtube.com', 'm.youtube.com', 'youtu.be' => 'https://www.youtube-nocookie.com/embed/' . $id,
            'vk.com', 'vkvideo.ru' => 'https://vk.com/video_ext.php?' . $id,
            'rutube.ru' => 'https://rutube.ru/play/embed/' . $id,
            default => 'https://player.twitch.tv/?channel=' . $id . '&parent=' . self::parentHost(),
        };
    }

    private static function tail(string $path): string
    {
        return self::safeId(trim(substr(strrchr('/' . trim($path, '/'), '/') ?: '', 1)));
    }

    /** Ids go into a URL we build — anything outside the alphabet is not an id. */
    private static function safeId(string $raw): string
    {
        return preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $raw) === 1 ? $raw : '';
    }

    /** VK needs oid+id, and both are numeric — anything else is not a VK video. */
    private static function vk(array $query): string
    {
        $oid = (string) ( $query['oid'] ?? '' );
        $id = (string) ( $query['id'] ?? '' );

        return preg_match('/^-?\d+$/', $oid) === 1 && preg_match('/^\d+$/', $id) === 1
            ? 'oid=' . $oid . '&id=' . $id
            : '';
    }

    private static function parentHost(): string
    {
        $host = function_exists('request') ? request()->getHost() : '';

        return preg_match('/^[a-z0-9.\-]{1,255}$/i', $host) === 1 ? $host : 'localhost';
    }
}
