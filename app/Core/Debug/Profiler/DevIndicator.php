<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler;

use Flute\Core\Http\CspNonce;
use Flute\Core\Modules\Icons\Services\IconFinder;

/**
 * The dev indicator, rendered into a shadow root so page CSS never reaches it. Dev-only: emitted only when Profiler::record() ran.
 */
final class DevIndicator
{
    private const SCRIPTS = [
        'state.js',
        'capture.js',
        'vitals.js',
        'pill.js',
        'chart.js',
        'views.js',
        'menu.js',
        'overlay.js',
    ];

    private const STYLES = ['devbar.css', 'overlay.css', 'motion.css'];

    /** @param array{token:string,method:string,url:string,status:int,ms:float,issues:list<mixed>,level:string,...} $summary */
    public static function render(array $summary): string
    {
        $boot = [
            'token' => $summary['token'],
            'method' => $summary['method'],
            'url' => $summary['url'],
            'status' => $summary['status'],
            'ms' => $summary['ms'],
            'issues' => count($summary['issues']),
            'level' => $summary['level'],
            'base' => '/_profiler',
            'title' => __('def.debug_message'),
            'locale' => translation()->getLocale(),
            'strings' => self::strings(),
            'mark' => self::mark(),
            'css' => implode("\n", array_map(self::asset(...), self::STYLES)),
        ];
        $json = json_encode(
            $boot,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES,
        );

        return (
            '<script type="application/json" data-flute-devbar-boot>'
            . ( $json ?: '{}' )
            . '</script><script'
            . CspNonce::attribute()
            . '>'
            . self::client()
            . '</script>'
        );
    }

    private static function client(): string
    {
        static $js = null;

        return $js ??= implode("\n", array_map(self::asset(...), self::SCRIPTS));
    }

    /** @return array<string,string> every `devbar.*` string in the current locale */
    private static function strings(): array
    {
        $keys = @include path('i18n/en/devbar.php');
        $out = [];
        foreach (is_array($keys) ? array_keys($keys) : [] as $key) {
            $out[(string) $key] = __('devbar.' . $key);
        }

        return $out;
    }

    private static function mark(): string
    {
        try {
            $finder = app(IconFinder::class);

            return $finder instanceof IconFinder ? (string) $finder->loadFile('flute.logo') : '';
        } catch (\Throwable) {
            return '';
        }
    }

    private static function asset(string $file): string
    {
        $path = __DIR__ . '/View/devbar/' . $file;

        return is_file($path) ? (string) file_get_contents($path) : '';
    }
}
