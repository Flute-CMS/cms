<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

/**
 * Side-column facts of a catalogue product, shared by the module, theme and installed pages.
 */
final class ProductFacts
{
    /**
     * @param array<string, mixed> $row normalized catalogue row (versions optional)
     * @return list<array<string, string>>
     */
    public static function for(array $row): array
    {
        $state = (string) ( $row['state'] ?? 'available' );
        $versions = array_values((array) ( $row['versions'] ?? [] ));
        $stamp = !empty($versions[0]['date']) ? strtotime((string) $versions[0]['date']) : false;

        $facts = [
            [
                'label' => 'admin-marketplace.labels.status',
                'value' => __('admin-marketplace.state.' . ( $state === 'available' ? 'not_installed' : $state )),
                'dot' => match ($state) {
                    'active' => 'success',
                    'update', 'incompatible', 'rebuild', 'unlicensed' => 'warning',
                    default => 'muted',
                },
            ],
            [
                'label' => 'admin-marketplace.labels.latest_version',
                'value' => self::v((string) ( $row['version'] ?? '' )),
            ],
        ];

        if (!empty($row['isInstalled'])) {
            $facts[] = [
                'label' => 'admin-marketplace.labels.installed_version',
                'value' => self::v((string) ( $row['installedVersion'] ?? '' )),
            ];
        }

        if ($stamp !== false) {
            $facts[] = [
                'label' => 'admin-marketplace.labels.updated',
                'value' => date(default_date_format(true), $stamp),
            ];
        }

        $facts[] = [
            'label' => 'admin-marketplace.labels.price',
            'value' => match (true) {
                empty($row['isPaid']) => __('admin-marketplace.labels.free'),
                !empty($row['subscribed']) => __('admin-marketplace.labels.subscribed'),
                !empty($row['owned']) => __('admin-marketplace.labels.owned'),
                ( $row['price'] ?? '' ) !== '' => (string) $row['price'],
                default => __('admin-marketplace.labels.paid_on_site'),
            },
        ];
        $facts[] = [
            'label' => 'admin-marketplace.labels.downloads',
            'value' => number_format((int) ( $row['downloads'] ?? 0 ), 0, '.', ' '),
        ];

        if (( $row['author'] ?? '' ) !== '') {
            $facts[] = ['label' => 'admin-marketplace.labels.author', 'value' => (string) $row['author']];
        }

        if (!empty($row['community'])) {
            $facts[] = [
                'label' => 'admin-marketplace.labels.source',
                'value' => __('admin-marketplace.labels.source_community'),
            ];
        }

        if (( $row['categoryLabel'] ?? '' ) !== '') {
            $facts[] = ['label' => 'admin-marketplace.labels.category', 'value' => (string) $row['categoryLabel']];
        }

        $facts[] = [
            'label' => 'admin-marketplace.labels.compatibility',
            'value' => __(match (true) {
                !empty($row['ioncubeWorker']) => 'admin-marketplace.compat.needs_fpm',
                !empty($row['incompatible']) => 'admin-marketplace.compat.needs_ioncube',
                !empty($row['encoded']) => 'admin-marketplace.compat.ioncube_ok',
                default => 'admin-marketplace.compat.ok',
            }, ['php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION]),
        ];

        return $facts;
    }

    private static function v(string $version): string
    {
        return $version !== '' ? 'v' . $version : '—';
    }
}
