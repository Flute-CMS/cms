<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Delivery\ConfigSnippets;
use Flute\Core\Delivery\DeliveryCheck;
use Flute\Core\Localization\LocaleText;
use Throwable;

/**
 * What the wizard page is rendered from: server facts (not asked again), answers kept across reloads, and stages still behind.
 */
final class InstallerPage
{
    private const ADVICE = [
        'ioncube_paths',
        'builtin_server',
        'zlib_output',
        'http2',
        'hints_need_http2',
        'images_no_gd',
        'variants_unwritable',
        'state_unwritable',
        'assets_unwritable',
        'opcache',
        'opcache_validate',
        'opcache_memory',
        'opcache_files',
        'memory_limit',
        'upload_max_filesize',
        'post_max_size',
        'cache_array',
        'cache_file',
        'cache_fallback',
        'sapi',
        'display_errors',
    ];

    /** @var array<string, array{code: string, name: string, flag: ?string, title: string, next: string}>|null */
    private ?array $languages = null;

    public function __construct(
        private readonly InstallerConfig $installer,
        private readonly SystemRequirements $requirements,
        private readonly HostingPanels $panels,
        private readonly GameStarters $starters,
        private readonly PanelConnect $connect,
        private readonly CacheBackend $cache,
    ) {
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        $lang = $this->language();
        $db = $this->installer->getParams('database');
        $email = (string) $this->installer->getParams('admin_email', '');
        $detected = $this->panels->detect();

        return [
            'lang' => $lang,
            'languages' => array_values($this->languages()),
            'check' => $this->requirements(),
            'panels' => $this->panels->all(),
            'panelService' => $this->panels,
            'panel' => $detected ?? 'fast',
            'panelDetected' => $detected !== null,
            'drivers' => DatabaseProbe::drivers(),
            'db' => is_array($db) ? $db : DatabaseProbe::fromEnvironment(),
            'email' => $email,
            'login' => (string) $this->installer->getParams('admin_login', ''),
            'siteName' => $email !== '' ? (string) config('app.name', '') : '',
            'siteUrl' => (string) config('app.url', '') ?: ( new SystemConfiguration() )->detectSiteUrl(),
            'timezone' => (string) config('app.timezone', 'UTC'),
            'starters' => $this->starters->all($lang),
            'done' => $this->installer->done(),
            'cron' => $this->cronLine(),
            'connect' => $this->connect->all(),
        ];
    }

    /**
     * The scheduler's command. Cron's own `php` is often another version, so the
     * binary beside the one serving this page is named when it can be seen.
     */
    public function cronLine(): string
    {
        $php = 'php';

        foreach ([PHP_BINDIR . '/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, PHP_BINDIR . '/php'] as $binary) {
            if (@is_executable($binary)) {
                $php = $binary;

                break;
            }
        }

        return (
            self::arg($php) . ' ' . self::arg(rtrim(str_replace('\\', '/', BASE_PATH), '/') . '/flute') . ' cron:run'
        );
    }

    public function language(): string
    {
        $chosen = (string) $this->installer->getParams('lang', '');

        if (isset($this->languages()[$chosen])) {
            return $chosen;
        }

        $preferred = substr((string) request()->getPreferredLanguage(array_keys($this->languages())), 0, 2);

        return $this->useLanguage(isset($this->languages()[$preferred]) ? $preferred : 'en');
    }

    /**
     * Every engine language the wizard is translated into, with the two phrases
     * its language screen shows before that language is chosen.
     *
     * @return array<string, array{code: string, name: string, flag: ?string, title: string, next: string}>
     */
    public function languages(): array
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $names = is_file($file = path('i18n/en/langs.php')) ? (array) include $file : [];
        $this->languages = [];

        foreach ((array) config('lang.all', ['en', 'ru']) as $code) {
            $code = (string) $code;

            if (preg_match('/^[a-z]{2}$/', $code) !== 1 || !is_file($file = path("i18n/{$code}/install.php"))) {
                continue;
            }

            $texts = (array) include $file;

            $this->languages[$code] = [
                'code' => $code,
                'name' => (string) ( $names[$code] ?? strtoupper($code) ),
                'flag' => LocaleText::flag($code),
                'title' => (string) ( $texts['lang']['title'] ?? 'Choose a language' ),
                'next' => (string) ( $texts['common']['next'] ?? 'Continue' ),
            ];
        }

        return $this->languages;
    }

    /** The wizard's language becomes the site's first language. */
    public function useLanguage(string $lang): string
    {
        if (!isset($this->languages()[$lang])) {
            return (string) config('lang.locale', 'en');
        }

        $config = (array) config('lang');
        $config['locale'] = $lang;
        $config['available'] = array_values(array_unique([...( (array) ( $config['available'] ?? [] ) ), $lang]));
        config()->set('lang', $config);
        // The first visit may come before `config/` is writable — the very thing the check step is there to say.
        try {
            $this->installer->setParam('lang', $lang);
        } catch (\Throwable $e) {
            logs('installer')->info('The language was not saved: ' . $e::class);
        }

        app()->setLang($lang);

        return $lang;
    }

    /**
     * @return array{ok: bool, groups: list<array{label: string, ok: bool}>, problems: list<array{kind: string, name: string, title: string, text: string, fix?: string}>, advice: list<array{key: string, title: string, text: string, fix: string, target: string}>, passed: int, total: int}
     */
    public function requirements(): array
    {
        $php = $this->requirements->checkPhpRequirements();
        $extensions = $this->requirements->checkExtensionRequirements();
        $directories = $this->requirements->checkDirectoryRequirements();
        $problems = [];

        foreach ($php as $row) {
            if (!$row['status']) {
                $problems[] = $this->problem('php', (string) $row['required'], ['current' => (string) $row['current']]);
            }
        }

        foreach ($extensions as $row) {
            if (!$row['status']) {
                $problems[] = $this->problem('ext', (string) $row['name']);
            }
        }

        foreach ($directories as $row) {
            if (!$row['status']) {
                $problems[] = $this->problem('dir', (string) $row['name'])
                + ['fix' => $this->ownIt((string) $row['name'])];
            }
        }

        $total = count($php) + count($extensions) + count($directories);
        $good = static fn(array $rows): int => count(array_filter(
            $rows,
            static fn(array $row): bool => (bool) $row['status'],
        ));

        return [
            'ok' => $problems === [],
            'groups' => [
                ['label' => 'PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'ok' => $good($php) === count($php)],
                [
                    'label' => __('install.check.extensions', [
                        'passed' => $good($extensions),
                        'total' => count($extensions),
                    ]),
                    'ok' => $good($extensions) === count($extensions),
                ],
                ['label' => __('install.check.folders'), 'ok' => $good($directories) === count($directories)],
            ],
            'problems' => $problems,
            'advice' => $this->advice(),
            'passed' => $total - count($problems),
            'total' => $total,
        ];
    }

    /**
     * No self-request: the site has no address yet, and the Host header is the visitor's to write.
     *
     * @return list<array{key: string, title: string, text: string, fix: string, target: string}>
     */
    public function advice(): array
    {
        try {
            $found = DeliveryCheck::report(request()->server->all(), probe: false);
        } catch (Throwable $e) {
            logs('installer')->info('The delivery check did not run: ' . $e::class);

            return [];
        }

        $out = [];
        foreach ($found as $item) {
            $key = (string) $item['key'];
            if ($item['severity'] === 'ok' || !in_array($key, self::ADVICE, true)) {
                continue;
            }
            if ($key === 'cache_file' && $this->cache->redis() !== null) {
                continue;
            }
            $exposed = $key === 'cache_file' ? $this->cache->exposed() : null;
            if ($exposed !== null) {
                $key = 'redis_shared';
                $item['params'] = ['where' => $exposed];
                $item['fix'] = ConfigSnippets::for($key, 'redis.conf');
            }

            $params = (array) $item['params'];
            $out[] = [
                'key' => $key,
                'title' => __("delivery.{$key}.title", $params),
                'text' => __("delivery.{$key}.text", $params),
                'fix' => (string) ( $item['fix']['snippet'] ?? '' ),
                'target' => (string) ( $item['fix']['target'] ?? '' ),
            ];
        }

        return $out;
    }

    private static function arg(string $path): string
    {
        return preg_match('#^[A-Za-z0-9_./:-]+$#', $path) === 1 ? $path : escapeshellarg($path);
    }

    private function ownIt(string $directory): string
    {
        $path = self::arg(rtrim(str_replace('\\', '/', BASE_PATH), '/') . '/' . $directory);
        $user = function_exists('posix_geteuid') ? posix_getpwuid(posix_geteuid())['name'] ?? '' : '';

        return ( $user !== '' ? "sudo chown -R {$user} {$path} && " : '' ) . "chmod -R u+rwX {$path}";
    }

    /**
     * @param array<string, string> $extra
     * @return array{kind: string, name: string, title: string, text: string}
     */
    private function problem(string $kind, string $name, array $extra = []): array
    {
        return [
            'kind' => $kind,
            'name' => $name,
            'title' => __("install.check.{$kind}.title", ['name' => $name] + $extra),
            'text' => __("install.check.{$kind}.text", ['name' => $name] + $extra),
        ];
    }
}
