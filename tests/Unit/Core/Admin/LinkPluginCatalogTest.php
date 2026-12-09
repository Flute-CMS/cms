<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\LinkPluginCatalog;
use Flute\Tests\Support\FluteTestCase;

/** A game's plugin download is the release file of its platform; without a readable release it is the releases page. */
final class LinkPluginCatalogTest extends FluteTestCase
{
    public function test_each_platform_gets_its_own_file_of_the_latest_release(): void
    {
        $base = 'https://github.com/Flute-CMS/flute-cs2/releases/download/v1.0.0/';
        $files = [
            'flute-cs2-css-1.0.0.zip',
            'flute-cs2-metamod-linux-1.0.0.zip',
            'flute-cs2-demos-css-1.0.0.zip',
            'flute-cs2-swiftly-1.0.0.zip',
            'flute-cs2-demos-swiftly-1.0.0.zip',
            'flute-cs2-demos-metamod-linux-1.0.0.zip',
            'flute-cs2-metamod-windows-1.0.0.zip',
            'flute-cs2-demos-metamod-windows-1.0.0.zip',
        ];
        $release = static fn(string $repo): array => (
            $repo === 'flute-cs2'
                ? [
                    'version' => '1.0.0',
                    'assets' => array_combine($files, array_map(static fn(string $f): string => $base . $f, $files)),
                ]
                : ['version' => null, 'assets' => []]
        );

        $cs2 = LinkPluginCatalog::builds('730', $release);
        self::assertSame(
            [
                'CounterStrikeSharp' => $base . $files[0],
                'SwiftlyS2' => $base . $files[3],
                'Metamod:Source · Linux' => $base . $files[1],
                'Metamod:Source · Windows' => $base . $files[6],
            ],
            array_column($cs2, 'url', 'platform'),
        );
        self::assertSame(['1.0.0'], array_values(array_unique(array_column($cs2, 'version'))));
        self::assertSame(
            [
                'CounterStrikeSharp' => $base . $files[2],
                'SwiftlyS2' => $base . $files[4],
                'Metamod:Source · Linux' => $base . $files[5],
                'Metamod:Source · Windows' => $base . $files[7],
            ],
            array_column(LinkPluginCatalog::demos('730', $release), 'url', 'platform'),
        );

        $rust = LinkPluginCatalog::builds('252490', $release);
        self::assertFalse($rust[0]['direct']);
        self::assertSame('https://github.com/Flute-CMS/flute-rust/releases/latest', $rust[0]['url']);

        self::assertSame([], LinkPluginCatalog::builds('304930', $release));
        self::assertSame(
            'https://github.com/Flute-CMS/flute-fivem/releases/latest',
            LinkPluginCatalog::builds('redm', $release)[0]['url'],
        );
        self::assertSame(
            ["Garry's Mod" => 'flute_setup "https://site" T'],
            LinkPluginCatalog::commands('4000', 'https://site', 'T'),
        );
        self::assertSame(
            ['CounterStrikeSharp', 'SwiftlyS2', 'Metamod:Source'],
            array_keys(LinkPluginCatalog::commands('730', 'https://site', 'T')),
        );
        self::assertSame(
            'css_flute_setup site T',
            LinkPluginCatalog::commands('730', 'https://site', 'T')['CounterStrikeSharp'],
        );
        self::assertSame(
            'mm_flute_setup "http://site" T',
            LinkPluginCatalog::commands('730', 'http://site', 'T')['Metamod:Source'],
        );
        foreach (['240', '440', '550', '10'] as $game) {
            foreach (LinkPluginCatalog::commands($game, 'https://site', 'T') as $line) {
                self::assertStringEndsWith('flute_setup "https://site" T', $line);
            }
        }
        self::assertSame(
            ['Oxide / Carbon' => 'flute.setup https://site T'],
            LinkPluginCatalog::commands('252490', 'https://site', 'T'),
        );
    }

    public function test_a_loader_build_is_not_taken_for_the_plugin_of_the_same_release(): void
    {
        foreach (['1.3.0', '1.3.0-rc.1'] as $version) {
            $base = 'https://github.com/Flute-CMS/flute-minecraft/releases/download/v' . $version . '/';
            $files = [
                'flute-minecraft-fabric-' . $version . '.jar',
                'flute-minecraft-neoforge-' . $version . '.jar',
                'flute-minecraft-paper-' . $version . '.jar',
            ];
            $release = static fn(): array => [
                'version' => $version,
                'assets' => array_combine($files, array_map(static fn(string $f): string => $base . $f, $files)),
            ];

            self::assertSame(
                ['Paper / Folia' => $base . $files[2], 'Fabric' => $base . $files[0], 'NeoForge' => $base . $files[1]],
                array_column(LinkPluginCatalog::builds('minecraft', $release), 'url', 'platform'),
                $version,
            );
        }
        self::assertSame(
            ['Paper / Folia' => '/flutelink setup https://site T'],
            LinkPluginCatalog::commands('minecraft', 'https://site', 'T'),
        );
    }

    public function test_the_demo_recorder_is_its_own_archive_of_the_game_release(): void
    {
        $base = 'https://github.com/Flute-CMS/flute-source/releases/download/v1.0.0/';
        $files = ['flute-source-demos-sourcemod-1.0.0.zip', 'flute-source-sourcemod-1.0.0.zip'];
        $release = static fn(string $repo): array => (
            $repo === 'flute-source'
                ? [
                    'version' => '1.0.0',
                    'assets' => array_combine($files, array_map(static fn(string $f): string => $base . $f, $files)),
                ]
                : ['version' => null, 'assets' => []]
        );

        self::assertSame($base . $files[1], LinkPluginCatalog::builds('240', $release)[0]['url']);
        self::assertSame($base . $files[0], LinkPluginCatalog::demos('240', $release)[0]['url']);
        self::assertSame(
            'https://github.com/Flute-CMS/flute-cs16/releases/latest',
            LinkPluginCatalog::demos('10', $release)[0]['url'],
        );
        self::assertSame([], LinkPluginCatalog::demos('252490', $release));
    }
}
