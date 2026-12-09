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
        // Grouped like the scope picker of the key form, in its order.
        $buckets = array_fill_keys(array_keys(ApiKeyScopes::GROUPS), []);
        $config = __('admin-apikey.scopes.group_config');

        $presets = [
            ['method' => 'GET', 'path' => '/api/v1', 'label' => __(self::T . 'discovery'), 'group' => $meta],
            ['method' => 'GET', 'path' => '/api/v1/resources', 'label' => __(self::T . 'resources'), 'group' => $meta],
        ];

        foreach ($registry->configResources() as $resource) {
            $ns = $resource->namespace();
            $title = ApiKeyScopes::title($resource->name(), $resource->label());
            $buckets['config'][] = [
                'method' => 'GET',
                'path' => '/api/v1/config/' . $ns,
                'label' => $title,
                'group' => $config,
            ];

            if ($resource->supportsWrite()) {
                $buckets['config'][] = [
                    'method' => 'PATCH',
                    'path' => '/api/v1/config/' . $ns,
                    'label' => __(self::T . 'write', ['title' => $title]),
                    'group' => $config,
                    'body' => "{\n  \"\": \"\"\n}",
                ];
            }
        }

        foreach ($registry->entityResources() as $resource) {
            $name = $resource->name();
            $title = ApiKeyScopes::title($name, $resource->label());
            $key = ApiKeyScopes::groupOf($name);
            $group = __('admin-apikey.scopes.group_' . $key);
            $buckets[$key][] = [
                'method' => 'GET',
                'path' => '/api/v1/' . $name,
                'label' => __(self::T . 'list', ['title' => $title]),
                'group' => $group,
            ];
            $buckets[$key][] = [
                'method' => 'GET',
                'path' => '/api/v1/' . $name . '/1',
                'label' => __(self::T . 'by_id', ['title' => $title]),
                'group' => $group,
            ];

            if ($resource->supportsWrite()) {
                $buckets[$key][] = [
                    'method' => 'PATCH',
                    'path' => '/api/v1/' . $name . '/1',
                    'label' => __(self::T . 'update', ['title' => $title]),
                    'group' => $group,
                    'body' => "{\n  \"\": \"\"\n}",
                ];
            }
        }

        return array_merge($presets, ...array_values($buckets));
    }
}
