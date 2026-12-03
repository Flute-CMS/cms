<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Support;

use Flute\Core\Api\ApiRegistry;

final class PlaygroundCatalog
{
    private const T = 'admin-apikey.playground.preset.';

    /**
     * @return list<array{method: string, path: string, label: string, group: string, body?: string}>
     */
    public static function presets(): array
    {
        $registry = app(ApiRegistry::class);
        $meta = __(self::T . 'group_meta');
        $config = __(self::T . 'group_config');
        $data = __(self::T . 'group_data');

        $presets = [
            ['method' => 'GET', 'path' => '/api/v1', 'label' => __(self::T . 'discovery'), 'group' => $meta],
            ['method' => 'GET', 'path' => '/api/v1/resources', 'label' => __(self::T . 'resources'), 'group' => $meta],
        ];

        foreach ($registry->configResources() as $resource) {
            $ns = $resource->namespace();
            $presets[] = [
                'method' => 'GET',
                'path' => '/api/v1/config/' . $ns,
                'label' => $resource->title(),
                'group' => $config,
            ];

            if ($resource->supportsWrite()) {
                $presets[] = [
                    'method' => 'PATCH',
                    'path' => '/api/v1/config/' . $ns,
                    'label' => __(self::T . 'write', ['title' => $resource->title()]),
                    'group' => $config,
                    'body' => "{\n  \"\": \"\"\n}",
                ];
            }
        }

        foreach ($registry->entityResources() as $resource) {
            $name = $resource->name();
            $presets[] = [
                'method' => 'GET',
                'path' => '/api/v1/' . $name,
                'label' => __(self::T . 'list', ['title' => $resource->title()]),
                'group' => $data,
            ];
            $presets[] = [
                'method' => 'GET',
                'path' => '/api/v1/' . $name . '/1',
                'label' => __(self::T . 'by_id', ['title' => $resource->title()]),
                'group' => $data,
            ];

            if ($resource->supportsWrite()) {
                $presets[] = [
                    'method' => 'PATCH',
                    'path' => '/api/v1/' . $name . '/1',
                    'label' => __(self::T . 'update', ['title' => $resource->title()]),
                    'group' => $data,
                    'body' => "{\n  \"\": \"\"\n}",
                ];
            }
        }

        return $presets;
    }
}
