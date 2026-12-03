<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Flute\Admin\Packages\Search\SelectRegistry;
use Throwable;

/**
 * Server half of a searchable, lazily-loaded select: the `data-*` contract and the pre-rendered selected options, since an async select has no list until the first fetch.
 */
final class RemoteSelect
{
    public static function isAvailable(string $alias): bool
    {
        try {
            $registry = app(SelectRegistry::class);

            return $registry->get($alias) !== null && $registry->canUserAccessAlias($alias);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * `data-*` attributes for the <select> element.
     *
     * @param  array{optionView?: string, itemView?: string, extraFields?: list<string>, minLength?: int, delay?: int} $overrides
     * @return array<string, string>
     */
    public static function attributes(string $alias, array $overrides = []): array
    {
        $config = self::config($alias);
        if ($config === null) {
            return [];
        }

        $attributes = [
            'data-mode' => 'async',
            'data-search-url' => (string) url('/admin/select/search'),
            'data-entity' => $alias,
            'data-display-field' => (string) ( $config['displayField'] ?? 'name' ),
            'data-value-field' => (string) ( $config['valueField'] ?? 'id' ),
            'data-search-min-length' => (string) ( $overrides['minLength'] ?? 2 ),
            'data-search-delay' => (string) ( $overrides['delay'] ?? 250 ),
            'data-preload' => 'true',
            'data-searchable' => 'true',
        ];

        $searchFields = $config['searchFields'] ?? [];
        if ($searchFields !== []) {
            $attributes['data-search-fields'] = (string) json_encode(array_values($searchFields));
        }

        $extraFields = $overrides['extraFields'] ?? $config['extraFields'] ?? [];
        if ($extraFields !== []) {
            $attributes['data-extra-fields'] = (string) json_encode(array_values($extraFields));
        }

        $optionView = $overrides['optionView'] ?? $config['optionView'] ?? null;
        if (is_string($optionView) && $optionView !== '') {
            $attributes['data-option-view'] = $optionView;
        }

        $itemView = $overrides['itemView'] ?? $config['itemView'] ?? null;
        if (is_string($itemView) && $itemView !== '') {
            $attributes['data-item-view'] = $itemView;
        }

        return $attributes;
    }

    /**
     * Selected values rendered as `[value => meta]`, ready for the option list.
     *
     * @param  array<string, mixed> $overrides
     * @return array<array-key, array<string, mixed>>
     */
    public static function preload(string $alias, mixed $value, array $overrides = []): array
    {
        $config = self::config($alias);
        if ($config === null || $value === null || $value === '' || $value === []) {
            return [];
        }

        try {
            $builder = new SelectOptionsBuilder(
                [
                    'entity' => $alias,
                    'displayField' => $config['displayField'] ?? 'name',
                    'valueField' => $config['valueField'] ?? 'id',
                ],
                optionView: $overrides['optionView'] ?? null,
                itemView: $overrides['itemView'] ?? null,
                extraFields: (array) ( $overrides['extraFields'] ?? [] ),
            );

            return $builder->preloadSelectedOptions($value) ?? [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function config(string $alias): ?array
    {
        try {
            $registry = app(SelectRegistry::class);
            $config = $registry->get($alias);

            return $config !== null && $registry->canUserAccessAlias($alias) ? $config : null;
        } catch (Throwable) {
            return null;
        }
    }
}
