<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use GuzzleHttp\Client;
use Throwable;

/**
 * Per-game Flute plugin builds: platform, release download and the console command binding the server to the site.
 */
final class LinkPluginCatalog
{
    private const ORG = 'Flute-CMS';
    private const CACHE_TTL = 21600;
    private const MISS_TTL = 900;

    private const LAST_GOOD_TTL = 2592000;

    /**
     * Build: [platform label, repository, release asset pattern, console setup command, how the URL is written].
     * The console reads `//` as a comment: true quotes the URL; 'bare' drops https:// for a plugin that puts it back
     * (some hosting web consoles strip the quotes).
     */
    private const CS2 = [
        [
            'CounterStrikeSharp',
            'flute-cs2',
            '/^flute-cs2-css-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'css_flute_setup',
            'bare',
        ],
        [
            'SwiftlyS2',
            'flute-cs2',
            '/^flute-cs2-swiftly-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'sw_flute_setup',
            'bare',
        ],
        [
            'Metamod:Source · Linux',
            'flute-cs2',
            '/^flute-cs2-metamod-linux-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'mm_flute_setup',
            'bare',
        ],
        [
            'Metamod:Source · Windows',
            'flute-cs2',
            '/^flute-cs2-metamod-windows-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'mm_flute_setup',
            'bare',
        ],
    ];
    private const SOURCEMOD = [[
        'SourceMod',
        'flute-source',
        '/^flute-source-sourcemod-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
        'sm_flute_setup',
        true,
    ]];
    private const FIVEM = [[
        'FiveM / RedM',
        'flute-fivem',
        '/^flute-fivem-fxserver-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
        'flute_setup',
    ]];
    private const GAMES = [
        '730' => self::CS2,
        '240' => self::SOURCEMOD,
        '440' => self::SOURCEMOD,
        '550' => self::SOURCEMOD,
        '10' => [[
            'AMX Mod X',
            'flute-cs16',
            '/^flute-cs16-amxx-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'flute_setup',
            true,
        ]],
        '4000' => [[
            'Garry\'s Mod',
            'flute-gmod',
            '/^flute-gmod-addon-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'flute_setup',
            true,
        ]],
        'samp' => [[
            'SA-MP / open.mp',
            'flute-samp',
            '/^flute-samp-filterscript-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'flute_setup',
        ]],
        '252490' => [[
            'Oxide / Carbon',
            'flute-rust',
            '/^flute-rust-oxide-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            'flute.setup',
        ]],
        'gta5' => self::FIVEM,
        'redm' => self::FIVEM,
        'minecraft' => [
            [
                'Paper / Folia',
                'flute-minecraft',
                '/^flute-minecraft-paper-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.jar$/',
                '/flutelink setup',
            ],
            [
                'Fabric',
                'flute-minecraft',
                '/^flute-minecraft-fabric-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.jar$/',
                '/flutelink setup',
            ],
            [
                'NeoForge',
                'flute-minecraft',
                '/^flute-minecraft-neoforge-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.jar$/',
                '/flutelink setup',
            ],
        ],
    ];
    /** Demo recorder builds, a separate archive of the same release; no setup command (it is configured in a cfg). */
    private const DEMOS = [
        '730' => [
            ['CounterStrikeSharp', 'flute-cs2', '/^flute-cs2-demos-css-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/', ''],
            ['SwiftlyS2', 'flute-cs2', '/^flute-cs2-demos-swiftly-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/', ''],
            [
                'Metamod:Source · Linux',
                'flute-cs2',
                '/^flute-cs2-demos-metamod-linux-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
                '',
            ],
            [
                'Metamod:Source · Windows',
                'flute-cs2',
                '/^flute-cs2-demos-metamod-windows-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
                '',
            ],
        ],
        '240' => [[
            'SourceMod',
            'flute-source',
            '/^flute-source-demos-sourcemod-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            '',
        ]],
        '440' => [[
            'SourceMod',
            'flute-source',
            '/^flute-source-demos-sourcemod-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            '',
        ]],
        '550' => [[
            'SourceMod',
            'flute-source',
            '/^flute-source-demos-sourcemod-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/',
            '',
        ]],
        '10' => [['AMX Mod X', 'flute-cs16', '/^flute-cs16-demos-amxx-\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?\.zip$/', '']],
    ];

    /**
     * Falls back to the releases page when the latest release cannot be read (no direct link, no version).
     *
     * @param (callable(string): array{version: ?string, assets: array<string, string>})|null $release the latest release of a repository
     * @return list<array{platform: string, plugin: string, command: string, version: ?string, url: string, direct: bool}>
     */
    public static function builds(string $game, ?callable $release = null): array
    {
        return self::resolve(self::GAMES[strtolower($game)] ?? [], $release);
    }

    /**
     * The demo recorder of a game, when it has one.
     *
     * @param (callable(string): array{version: ?string, assets: array<string, string>})|null $release
     * @return list<array{platform: string, plugin: string, command: string, version: ?string, url: string, direct: bool}>
     */
    public static function demos(string $game, ?callable $release = null): array
    {
        return self::resolve(self::DEMOS[strtolower($game)] ?? [], $release);
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4?: bool|'bare'}> $entries
     * @param (callable(string): array{version: ?string, assets: array<string, string>})|null $release
     * @return list<array{platform: string, plugin: string, command: string, version: ?string, url: string, direct: bool}>
     */
    private static function resolve(array $entries, ?callable $release): array
    {
        $latest = $release ?? self::latest(...);
        $builds = [];
        foreach ($entries as [$platform, $repo, $pattern, $command]) {
            $release = $latest($repo);
            $file = null;
            foreach ($release['assets'] as $name => $url) {
                if (preg_match($pattern, $name) === 1) {
                    $file = $url;
                    break;
                }
            }
            $builds[] = [
                'platform' => $platform,
                'plugin' => $repo,
                'command' => $command,
                'version' => $release['version'],
                'url' => $file ?? 'https://github.com/' . self::ORG . '/' . $repo . '/releases/latest',
                'direct' => $file !== null,
            ];
        }

        return $builds;
    }

    /**
     * @return array<string, string> platform label => line
     */
    public static function commands(string $game, string $siteUrl, string $token): array
    {
        $lines = [];
        foreach (self::GAMES[strtolower($game)] ?? [] as $build) {
            [$platform, , , $command] = $build;
            $url = match ($build[4] ?? false) {
                'bare' => str_starts_with($siteUrl, 'https://') ? substr($siteUrl, 8) : '"' . $siteUrl . '"',
                true => '"' . $siteUrl . '"',
                default => $siteUrl,
            };
            $line = $command . ' ' . $url . ' ' . $token;
            if (!in_array($line, $lines, true)) {
                $lines[explode(' · ', $platform)[0]] = $line;
            }
        }

        return $lines;
    }

    /** @return array{version: ?string, assets: array<string, string>} */
    private static function latest(string $repo): array
    {
        $key = 'admin.link_plugin.release.' . $repo;
        $cached = cache()->get($key);
        if (is_array($cached) && is_array($cached['assets'] ?? null)) {
            return ['version' => $cached['version'] ?? null, 'assets' => $cached['assets']];
        }

        $release = ['version' => null, 'assets' => []];
        try {
            $body = (new Client(['connect_timeout' => 2, 'timeout' => 3]))
                ->get('https://api.github.com/repos/' . self::ORG . '/' . $repo . '/releases/latest', [
                    'headers' => ['Accept' => 'application/vnd.github+json', 'User-Agent' => 'Flute-CMS'],
                ])
                ->getBody()
                ->getContents();
            $data = json_decode($body, true);
            if (is_array($data)) {
                $release['version'] = ltrim((string) ( $data['tag_name'] ?? '' ), 'v') ?: null;
                foreach ((array) ( $data['assets'] ?? [] ) as $asset) {
                    if (is_string($asset['name'] ?? null) && is_string($asset['browser_download_url'] ?? null)) {
                        $release['assets'][$asset['name']] = $asset['browser_download_url'];
                    }
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — GitHub is down or the repository is not public: the releases page is linked instead.
        }
        if ($release['version'] !== null) {
            cache()->set($key . '.last', $release, self::LAST_GOOD_TTL);
        } else {
            // A failed refresh (rate limit, outage) keeps the last release read, so the download list does not change shape.
            $last = cache()->get($key . '.last');
            if (is_array($last) && is_array($last['assets'] ?? null)) {
                $release = ['version' => $last['version'] ?? null, 'assets' => $last['assets']];
            }
        }
        cache()->set($key, $release, $release['version'] !== null ? self::CACHE_TTL : self::MISS_TTL);

        return $release;
    }
}
