<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Support;

use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Turns a pasted profile link into a social binding: network by host, handle by path.
 */
final class SocialLinkParser
{
    /** @var array<string, string> host (without www.) => SocialNetwork::$key */
    private const HOSTS = [
        'steamcommunity.com' => 'Steam',
        'discord.gg' => 'Discord',
        'discord.com' => 'Discord',
        'discordapp.com' => 'Discord',
        't.me' => 'Telegram',
        'telegram.me' => 'Telegram',
        'twitch.tv' => 'Twitch',
        'twitter.com' => 'Twitter',
        'x.com' => 'Twitter',
        'github.com' => 'GitHub',
        'gitlab.com' => 'GitLab',
        'vk.com' => 'Vkontakte',
        'vk.ru' => 'Vkontakte',
        'youtube.com' => 'YouTube',
        'youtu.be' => 'YouTube',
        'kick.com' => 'Kick',
        'instagram.com' => 'Instagram',
        'facebook.com' => 'Facebook',
        'fb.com' => 'Facebook',
        'reddit.com' => 'Reddit',
        'open.spotify.com' => 'Spotify',
        'spotify.com' => 'Spotify',
        'tiktok.com' => 'TikTok',
        'patreon.com' => 'Patreon',
        'linkedin.com' => 'LinkedIn',
        'boosty.to' => 'Boosty',
        'yandex.ru' => 'Yandex',
    ];

    /**
     * @return array{network: SocialNetwork, value: string, url: string}|null null when the
     *         host is unknown, the handle is missing or that network is not installed
     */
    public static function parse(string $link): ?array
    {
        $url = self::normalize($link);
        if ($url === null) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        $key = self::HOSTS[$host] ?? null;
        if ($key === null) {
            return null;
        }

        $value = self::handle((string) parse_url($url, PHP_URL_PATH));
        if ($value === '') {
            return null;
        }

        $network = self::network($key);
        if ($network === null) {
            return null;
        }

        return ['network' => $network, 'value' => $value, 'url' => $url];
    }

    /**
     * Networks this parser recognises that are also installed; never promise one the site lacks.
     *
     * @return list<string>
     */
    public static function supported(): array
    {
        $installed = [];
        foreach (SocialNetwork::findAll() as $network) {
            $installed[strtolower($network->key)] = $network->key;
        }

        $out = [];
        foreach (array_unique(array_values(self::HOSTS)) as $key) {
            if (isset($installed[strtolower($key)])) {
                $out[] = $installed[strtolower($key)];
            }
        }

        return $out;
    }

    /**
     * A link keeps its URL and yields the handle; a bare nickname is stored as-is, so any site works.
     *
     * @return array{value: string, url: ?string}
     */
    public static function split(string $input): array
    {
        $input = trim($input);

        if ($input === '' || !preg_match('~^(https?://|[\w.-]+\.[a-z]{2,}/)~i', $input)) {
            return ['value' => ltrim($input, '@'), 'url' => null];
        }

        $url = self::normalize($input);
        if ($url === null) {
            return ['value' => ltrim($input, '@'), 'url' => null];
        }

        $handle = self::handle((string) parse_url($url, PHP_URL_PATH));

        return [
            'value' => $handle !== '' ? $handle : (string) parse_url($url, PHP_URL_HOST),
            'url' => $url,
        ];
    }

    private static function normalize(string $link): ?string
    {
        $link = trim($link);
        if ($link === '') {
            return null;
        }

        if (!preg_match('~^https?://~i', $link)) {
            $link = 'https://' . ltrim($link, '/');
        }

        return filter_var($link, FILTER_VALIDATE_URL) === false ? null : $link;
    }

    private static function handle(string $path): string
    {
        $segments = array_values(array_filter(explode('/', $path), static fn($s) => trim($s) !== ''));
        if ($segments === []) {
            return '';
        }

        return ltrim(urldecode((string) end($segments)), '@');
    }

    private static function network(string $key): ?SocialNetwork
    {
        foreach (SocialNetwork::findAll() as $network) {
            if (strtolower($network->key) === strtolower($key)) {
                return $network;
            }
        }

        return null;
    }
}
