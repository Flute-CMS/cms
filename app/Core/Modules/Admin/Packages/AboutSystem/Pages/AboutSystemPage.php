<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Pages;

use Flute\Admin\Packages\AboutSystem\Handlers\PruneCacheAction;
use Flute\Admin\Packages\AboutSystem\Handlers\RecheckDeliveryAction;
use Flute\Admin\Packages\AboutSystem\Helpers\AboutSystemHelper;
use Flute\Admin\Packages\AboutSystem\Support\AboutEnvironment;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Cache\CacheMaintenance;
use Flute\Core\Delivery\DeliveryCheck;

/**
 * About the install: what needs fixing, how much room is left, what the cache eats, and what the install is.
 */
final class AboutSystemPage extends Page
{
    public function title(): ?string
    {
        return 'admin-about-system.sections.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public function schema(PageContext $ctx): Schema
    {
        $health = AboutSystemHelper::getSystemHealth();
        $usage = AboutSystemHelper::getResourceUsage();
        $php = AboutSystemHelper::getPhpInfo();
        $server = AboutSystemHelper::getServerInfo();
        $system = AboutSystemHelper::getSystemInfo();

        return Schema::make(array_values(array_filter([
            $this->header(),
            $this->folders(),
            $this->delivery(),
            $this->pulse($health, $usage),
            $this->storage((int) ( $health['disk_usage']['free'] ?? 0 )),
            AboutEnvironment::cards($system, $php, $server),
            $this->extensions(),
        ])));
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('pruneCache')->authorize('admin.boss')->handler(PruneCacheAction::class),
        );
        $registry->register(
            ActionDescriptor::make('recheckDelivery')->authorize('admin.boss')->handler(RecheckDeliveryAction::class),
        );

        return $registry;
    }

    private function header(): Component
    {
        return Component::make('page-header', 'about-header')
            ->props([
                'title' => 'admin-about-system.sections.title',
                'description' => 'admin-about-system.sections.description',
                'icon' => 'sl.linear.info-circle',
                'docs' => 'maintenance/about-system',
            ])
            ->children([
                Component::make('button', 'about-report')->props([
                    'label' => 'admin-about-system.report.download',
                    'icon' => 'sl.linear.download',
                    'variant' => 'secondary',
                    'href' => (string) url('/admin/about-system/download-report'),
                    'download' => true,
                ]),
            ]);
    }

    private function folders(): ?Component
    {
        $rows = [];

        foreach (AboutSystemHelper::getDirectoryPermissions() as $key => $dir) {
            if (( $dir['problem'] ?? null ) === null) {
                continue;
            }

            $rows[] = Component::make('attention-row', 'about-advice-dir-' . md5($key))->props([
                'icon' => 'sl.linear.folder-security',
                'title' => __('admin-about-system.advice.directory.title', ['path' => $dir['path']]),
                'desc' => rtrim((string) $dir['problem'], '.') . '. ' . $dir['hint'],
                'href' => '',
                'variant' => 'high',
            ]);
        }

        if ($rows === []) {
            return null;
        }

        return Component::make('section', 'about-advice')
            ->props(['title' => 'admin-about-system.sections.optimization.title'])
            ->children([Component::make('home-attention', 'about-advice-list')->children($rows)]);
    }

    /** What the server does with compression, caching and early hints, with config lines for the fixes. */
    private function delivery(): Component
    {
        return Component::make('section', 'about-delivery')
            ->props(['title' => 'delivery.section'])
            ->children([
                $this->raw('about-delivery-list', 'admin-about-system::next.delivery', [
                    'findings' => DeliveryCheck::report(request()->server->all()),
                ]),
                Component::make('button', 'about-delivery-recheck')->props([
                    'label' => 'delivery.recheck',
                    'icon' => 'sl.linear.refresh',
                    'variant' => 'secondary',
                    'action' => 'recheckDelivery',
                ]),
            ]);
    }

    /**
     * @param array<string, mixed> $health
     * @param array<string, mixed> $usage
     */
    private function pulse(array $health, array $usage): Component
    {
        $ramTotal = (int) ( $usage['ram']['total'] ?? 0 );
        $ramPct = (int) ( $usage['ram']['percent'] ?? 0 );
        $diskPct = (int) ( $health['disk_usage']['percentage'] ?? 0 );

        // Plain numbers only: CPU as a share of the cores, RAM only when the
        // host exposes it (a "—" tile explains nothing).
        $items = [
            [
                'value' => AboutSystemHelper::formatBytes((int) ( $health['memory_usage']['current'] ?? 0 )),
                'label' => 'admin-about-system.labels.memory_usage',
                'hint' => __('admin-about-system.pulse.of_limit', [
                    'limit' => AboutEnvironment::iniSize(ini_get('memory_limit')),
                ]),
            ],
        ];

        if ($ramTotal > 0) {
            $items[] = [
                'value' => $ramPct . '%',
                'label' => 'admin-about-system.labels.ram_usage',
                'hint' =>
                    AboutSystemHelper::formatBytes((int) $usage['ram']['used'], 1)
                        . ' / '
                        . AboutSystemHelper::formatBytes($ramTotal, 1),
                'tone' => $this->tone($ramPct),
            ];
        }

        $items[] = [
            'value' => $diskPct . '%',
            'label' => 'admin-about-system.labels.disk_usage',
            'hint' => __('admin-about-system.pulse.disk_free', [
                ':free' => AboutSystemHelper::formatBytes((int) ( $health['disk_usage']['free'] ?? 0 ), 1),
            ]),
            'tone' => $this->tone($diskPct),
        ];

        $cores = self::cores();
        $load = $usage['cpu_load']['5min'] ?? null;
        if ($cores > 0 && is_numeric($load)) {
            $cpuPct = (int) round(( (float) $load / $cores ) * 100);
            $items[] = [
                'value' => $cpuPct . '%',
                'label' => 'admin-about-system.labels.cpu_load',
                'hint' => __('admin-about-system.pulse.cpu_cores', [':cores' => $cores]),
                'tone' => $this->tone($cpuPct),
            ];
        }

        return Component::make('stats-strip', 'about-pulse')->props(['items' => $items]);
    }

    /** Logical CPUs from /proc/cpuinfo (Linux); 0 = unknown, the tile is skipped. */
    private static function cores(): int
    {
        $info = (string) @file_get_contents('/proc/cpuinfo');

        return (int) preg_match_all('/^processor\s*:/m', $info);
    }

    private function tone(int $pct): string
    {
        return match (true) {
            $pct >= 90 => 'danger',
            $pct >= 70 => 'warning',
            default => '',
        };
    }

    private function storage(int $diskFree): Component
    {
        $stats = $this->storageStats();

        $bytes = 0;
        $files = 0;
        foreach ($stats as $info) {
            $bytes += (int) $info['bytes'];
            $files += (int) $info['files'];
        }

        return Component::make('card', 'about-storage')
            ->props([
                'title' => 'admin-about-system.storage.title',
                'icon' => 'sl.linear.broom',
                'description' => __('admin-about-system.storage.summary', [
                    ':size' => AboutSystemHelper::formatBytes($bytes, 1),
                    ':files' => $files,
                    ':free' => AboutSystemHelper::formatBytes($diskFree, 1),
                ]),
            ])
            ->children([
                $this->raw('about-storage-bar', 'admin-about-system::next.storage', [
                    'storage' => $stats,
                    'totalBytes' => $bytes,
                ]),
                Component::make('button', 'about-prune')->props([
                    'label' => 'admin-about-system.storage.prune',
                    'icon' => 'sl.linear.broom',
                    'variant' => 'secondary',
                    'action' => 'pruneCache',
                ]),
            ]);
    }

    /**
     * @return array<string, array{bytes:int, files:int, capped:bool}>
     */
    private function storageStats(): array
    {
        return (array) cache()->callback(
            'admin_about_system_storage_stats',
            static fn(): array => CacheMaintenance::directoryStats(),
            600,
        );
    }

    private function extensions(): Component
    {
        $all = AboutSystemHelper::getRequiredExtensions();

        $absent = [];
        $required = 0;
        foreach ($all as $name => $info) {
            if ($info['loaded']) {
                continue;
            }

            $required += $info['required'] ? 1 : 0;
            $absent[] = [
                'label' => (string) $name,
                'value' =>
                    __('admin-about-system.extensions.items.' . $name)
                        . ' · '
                        . __('admin-about-system.extensions.group.' . ( $info['required'] ? 'required' : 'optional' )),
                'dot' => $info['required'] ? 'danger' : 'warning',
            ];
        }

        $installed = __('admin-about-system.extensions.installed', [
            ':loaded' => count($all) - count($absent),
            ':total' => count($all),
        ]);

        return Component::make('card', 'about-extensions')
            ->props([
                'title' => 'admin-about-system.sections.requirements.title',
                'icon' => 'sl.linear.widget',
                'description' => $absent === []
                    ? $installed
                    : $installed
                    . ' '
                    . __('admin-about-system.extensions.' . ( $required > 0 ? 'missing' : 'optional_missing' )),
            ])
            ->children(
                $absent === []
                    ? []
                    : [
                        Component::make('fact-list', 'about-extensions-list')->props(['items' => $absent]),
                    ],
            );
    }

    /** @param array<string, mixed> $data */
    private function raw(string $id, string $view, array $data): Component
    {
        return Component::make('raw', $id)->props([
            'html' => (string) view($view, $data)->toHtml(),
        ]);
    }
}
