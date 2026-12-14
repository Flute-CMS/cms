<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Support;

use Flute\Admin\Packages\AboutSystem\Helpers\AboutSystemHelper;
use Flute\Admin\UI\Schema\Component;

/** What this install is: the engine, PHP and the server, as three fact cards. */
final class AboutEnvironment
{
    /**
     * @param array<string, mixed> $system
     * @param array<string, mixed> $php
     * @param array<string, mixed> $server
     */
    public static function cards(array $system, array $php, array $server): Component
    {
        $enabled = static fn(mixed $value): string => (string) $value === 'Enabled' ? 'success' : 'warning';
        $state = static fn(mixed $value): string => __(match ((string) $value) {
            'Enabled' => 'admin-about-system.labels.state_on',
            'Disabled' => 'admin-about-system.labels.state_off',
            default => 'admin-about-system.labels.state_missing',
        });

        return Component::make('grid', 'about-env')
            ->props(['columns' => 3])
            ->children([
                Component::make('card', 'about-env-flute')
                    ->props([
                        'title' => 'admin-about-system.sections.system_info.title',
                        'icon' => 'sl.linear.info-circle',
                    ])
                    ->children([
                        Component::make('fact-list', 'about-env-flute-facts')->props([
                            'items' => [
                                [
                                    'label' => 'admin-about-system.labels.version',
                                    'value' => (string) ( $system['version'] ?? '' ),
                                    'copy' => true,
                                ],
                                [
                                    'label' => 'admin-about-system.labels.author',
                                    'value' => (string) ( $system['author'] ?? '' ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.license',
                                    'value' => (string) ( $system['license'] ?? '' ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.project_link',
                                    'value' => (string) ( $system['project_link'] ?? '' ),
                                    'copy' => true,
                                ],
                            ],
                        ]),
                        Component::make('raw', 'about-env-diagnostics')->props([
                            'html' => (string) view('admin-about-system::next.diagnostics', [
                                'text' => AboutDiagnostics::text($server),
                            ])->toHtml(),
                        ]),
                    ]),
                Component::make('card', 'about-env-php')
                    ->props([
                        'title' => 'admin-about-system.sections.php_info.title',
                        'icon' => 'sl.linear.code',
                    ])
                    ->children([
                        Component::make('fact-list', 'about-env-php-facts')->props([
                            'items' => [
                                [
                                    'label' => 'admin-about-system.labels.php_version',
                                    'value' => (string) ( $php['version'] ?? '' ),
                                    'dot' => AboutSystemHelper::checkPhpVersion() ? 'success' : 'danger',
                                ],
                                [
                                    'label' => 'ionCube Loader',
                                    'value' => !empty($php['ioncube_loaded'])
                                        ? $php['ioncube_version'] ?? __('admin-about-system.labels.ioncube_loaded')
                                        : __('admin-about-system.labels.ioncube_not_loaded'),
                                    'dot' => !empty($php['ioncube_loaded']) ? 'success' : 'muted',
                                ],
                                [
                                    'label' => 'admin-about-system.labels.opcache',
                                    'value' => $state($php['opcache'] ?? ''),
                                    'dot' => $enabled($php['opcache'] ?? ''),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.jit',
                                    'value' => $state($php['jit'] ?? ''),
                                    'dot' => $enabled($php['jit'] ?? ''),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.memory_limit',
                                    'value' => self::iniSize($php['memory_limit'] ?? ''),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.max_execution_time',
                                    'value' => trans_choice(
                                        'admin-about-system.pulse.seconds',
                                        (int) ini_get('max_execution_time'),
                                    ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.upload_max_filesize',
                                    'value' => self::iniSize($php['upload_max_filesize'] ?? ''),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.post_max_size',
                                    'value' => self::iniSize($php['post_max_size'] ?? ''),
                                ],
                            ],
                        ]),
                    ]),
                Component::make('card', 'about-env-server')
                    ->props([
                        'title' => 'admin-about-system.sections.server_info.title',
                        'icon' => 'sl.linear.server-minimalistic',
                    ])
                    ->children([
                        Component::make('fact-list', 'about-env-server-facts')->props([
                            'items' => [
                                [
                                    'label' => 'admin-about-system.labels.operating_system',
                                    'value' => (string) ( $server['operating_system'] ?? '' ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.server_software',
                                    'value' => (string) ( $server['server_software'] ?? '' ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.database',
                                    'value' => (string) ( $server['database'] ?? '' ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.session_storage',
                                    'value' => __('admin-about-system.session_drivers.' . session()->getDriver()),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.server_name',
                                    'value' => (string) ( $server['server_name'] ?? '' ),
                                ],
                                [
                                    'label' => 'admin-about-system.labels.document_root',
                                    'value' => (string) ( $server['document_root'] ?? '' ),
                                    'copy' => true,
                                ],
                                [
                                    'label' => 'admin-about-system.labels.disk_free_space',
                                    'value' => (string) ( $server['disk_free_space'] ?? '' ),
                                ],
                            ],
                        ]),
                    ]),
            ]);
    }

    /** "128M" from php.ini as "128 MB"; -1 means PHP sets no limit. */
    public static function iniSize(mixed $value): string
    {
        $value = trim((string) $value);

        return match (true) {
            $value === '' => '',
            $value === '-1' => (string) __('admin-about-system.pulse.no_limit'),
            default => AboutSystemHelper::formatBytes(AboutSystemHelper::convertToBytes($value), 1),
        };
    }
}
