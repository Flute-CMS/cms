<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Closure;

/**
 * Hosting control panels the installer guides through; texts are in install.panels.<key>.*.
 */
final class HostingPanels
{
    public const OWN = 'own';

    /**
     * `account` captures the hosting login from the site path; panels with
     * `prefixed` put it in front of every database and database user name.
     *
     * @var array<string, array{name: string, markers: list<string>, account: ?string, prefixed: bool}>
     */
    private const PANELS = [
        'fast' => [
            'name' => 'FASTPANEL',
            'markers' => ['/usr/local/fastpanel2'],
            'account' => null,
            'prefixed' => false,
        ],
        'isp' => [
            'name' => 'ispmanager',
            'markers' => ['/usr/local/mgr5'],
            'account' => null,
            'prefixed' => false,
        ],
        'hestia' => [
            'name' => 'HestiaCP',
            'markers' => ['/usr/local/hestia'],
            'account' => '#^/home/([^/]+)/web/#',
            'prefixed' => true,
        ],
        'cpanel' => [
            'name' => 'cPanel',
            'markers' => ['/usr/local/cpanel'],
            'account' => '#^/home\d*/([^/]+)/(?:public_html|domains)\b#',
            'prefixed' => true,
        ],
        'plesk' => [
            'name' => 'Plesk',
            'markers' => ['/usr/local/psa', '/opt/psa'],
            'account' => '#^/var/www/vhosts/#',
            'prefixed' => false,
        ],
        self::OWN => [
            'name' => '',
            'markers' => [],
            'account' => null,
            'prefixed' => false,
        ],
    ];

    private string $basePath;

    /** @var Closure(string): bool */
    private Closure $exists;

    /**
     * @param (Closure(string): bool)|null $exists marker probe; a restricted open_basedir answers false
     */
    public function __construct(?string $basePath = null, ?Closure $exists = null)
    {
        $this->basePath = str_replace('\\', '/', $basePath ?? ( defined('BASE_PATH') ? BASE_PATH : '' ));
        $this->exists = $exists ?? static fn(string $path): bool => @is_dir($path);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(self::PANELS);
    }

    public function has(string $key): bool
    {
        return isset(self::PANELS[$key]);
    }

    /**
     * The panel this server runs under: its own directory first, then a site path only it uses.
     */
    public function detect(): ?string
    {
        foreach (self::PANELS as $key => $panel) {
            foreach ($panel['markers'] as $marker) {
                if (( $this->exists )($marker)) {
                    return $key;
                }
            }
        }

        foreach (self::PANELS as $key => $panel) {
            if ($panel['account'] !== null && preg_match($panel['account'], $this->basePath) === 1) {
                return $key;
            }
        }

        return null;
    }

    /** What the panel puts in front of a database name, `bob_` for the account `bob`. */
    public function prefix(string $key): string
    {
        $panel = self::PANELS[$key] ?? null;

        if ($panel === null || !$panel['prefixed'] || $panel['account'] === null) {
            return '';
        }

        if (preg_match($panel['account'], $this->basePath, $match) !== 1) {
            return '';
        }

        return preg_replace('/[^a-zA-Z0-9]/', '', $match[1]) . '_';
    }

    /**
     * @return list<array{key: string, name: string, prefix: string, logo: ?string}>
     */
    public function all(): array
    {
        $out = [];

        foreach (self::PANELS as $key => $panel) {
            $out[] = [
                'key' => $key,
                'name' => $panel['name'] !== '' ? $panel['name'] : (string) __('install.panels.own.name'),
                'prefix' => $this->prefix($key),
                'logo' => $this->image($key . '.svg'),
            ];
        }

        return $out;
    }

    /** A screenshot of the panel in this language, English when there is no such one. */
    public function shot(string $key, string $screen, string $lang): ?string
    {
        return $this->image("{$key}-{$screen}.{$lang}.webp") ?? $this->image("{$key}-{$screen}.en.webp");
    }

    /**
     * A short screen recording of the same path, when one was made for this panel.
     *
     * @return array{webm: ?string, mp4: ?string, poster: ?string}|null
     */
    public function clip(string $key, string $screen, string $lang): ?array
    {
        foreach ([$lang, 'en'] as $try) {
            $webm = $this->image("{$key}-{$screen}.{$try}.webm");
            $mp4 = $this->image("{$key}-{$screen}.{$try}.mp4");

            if ($webm !== null || $mp4 !== null) {
                return [
                    'webm' => $webm,
                    'mp4' => $mp4,
                    'poster' => $this->image("{$key}-{$screen}.{$try}.poster.webp"),
                ];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function steps(string $key, string $guide): array
    {
        $id = "install.panels.{$key}.{$guide}";
        $text = (string) __($id);

        return $text === $id ? [] : array_values(array_filter(array_map(trim(...), explode("\n", $text))));
    }

    private function image(string $file): ?string
    {
        $relative = 'assets/img/installer/panels/' . $file;

        return is_file(rtrim($this->basePath, '/') . '/public/' . $relative) ? $relative : null;
    }
}
