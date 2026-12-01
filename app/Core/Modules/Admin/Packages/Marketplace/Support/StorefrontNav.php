<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Marketplace\Support;

/**
 * Left-rail filters: links rewrite the table's filter param and show global bucket counts, not counts after other filters.
 */
final class StorefrontNav
{
    /** Rail order: what a game community looks for first. */
    private const CATEGORY_ORDER = ['game', 'shop', 'payment', 'content', 'steam', 'ui', 'utility'];

    /**
     * @param list<array<string, mixed>> $rows full normalized catalog
     * @param array<string, mixed>       $query current request query
     * @return list<array{key: string, title: string, items: list<array{label: string, value: string, count: int|null, href: string, active: bool, icon: string|null}>}>
     */
    public static function build(array $rows, array $query, string $namespace): array
    {
        $counts = self::counts($rows);
        $active = (array) ( $query[$namespace . '_filters'] ?? [] );

        $groups = [
            [
                'key' => 'status',
                'title' => 'admin-marketplace.nav.show',
                'items' => [
                    ['', 'admin-marketplace.labels.all_modules', $counts['total'], 'sl.linear.widget-4'],
                    [
                        'installed',
                        'admin-marketplace.labels.installed_only',
                        $counts['installed'],
                        'sl.linear.check-circle',
                    ],
                    [
                        'updates',
                        'admin-marketplace.labels.updates_available',
                        $counts['updates'],
                        'sl.linear.refresh-circle',
                    ],
                    [
                        'not_installed',
                        'admin-marketplace.labels.not_installed',
                        $counts['not_installed'],
                        'sl.linear.download',
                    ],
                ],
            ],
            [
                'key' => 'price',
                'title' => 'admin-marketplace.labels.price',
                'items' => [
                    ['', 'admin-marketplace.labels.all_modules', null, null],
                    ['free', 'admin-marketplace.labels.free_only', $counts['free'], null],
                    ['paid', 'admin-marketplace.labels.paid_only', $counts['paid'], null],
                ],
            ],
        ];

        if ($counts['categories'] !== []) {
            $items = [['', 'admin-marketplace.labels.all_categories', $counts['total'], null]];
            foreach (self::CATEGORY_ORDER as $category) {
                if (isset($counts['categories'][$category])) {
                    $items[] = [
                        $category,
                        'admin-marketplace.categories.' . $category,
                        $counts['categories'][$category],
                        null,
                    ];
                }
            }

            $groups[] = ['key' => 'category', 'title' => 'admin-marketplace.labels.categories', 'items' => $items];
        }

        return array_values(array_map(static fn(array $group): array => [
            'key' => $group['key'],
            'title' => $group['title'],
            'items' => array_values(array_map(static fn(array $item): array => [
                'label' => (string) $item[1],
                'value' => (string) $item[0],
                'count' => $item[2],
                'icon' => $item[3],
                'active' => (string) ( $active[$group['key']] ?? '' ) === (string) $item[0],
                'href' => self::href($query, $namespace, $group['key'], (string) $item[0]),
            ], $group['items'])),
        ], $groups));
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{total: int, installed: int, updates: int, not_installed: int, free: int, paid: int, categories: array<string, int>}
     */
    private static function counts(array $rows): array
    {
        $counts = [
            'total' => 0,
            'installed' => 0,
            'updates' => 0,
            'not_installed' => 0,
            'free' => 0,
            'paid' => 0,
            'categories' => [],
        ];

        foreach ($rows as $row) {
            $counts['total']++;
            empty($row['isInstalled']) ? $counts['not_installed']++ : $counts['installed']++;
            if (!empty($row['needsUpdate'])) {
                $counts['updates']++;
            }
            empty($row['isPaid']) ? $counts['free']++ : $counts['paid']++;

            $category = (string) ( $row['category'] ?? '' );
            if ($category !== '') {
                $counts['categories'][$category] = ( $counts['categories'][$category] ?? 0 ) + 1;
            }
        }

        return $counts;
    }

    /**
     * Current query with one filter replaced (empty value clears it) and paging reset.
     *
     * @param array<string, mixed> $query
     */
    /** Public so banners can link into the same filtered view the rail builds. */
    public static function href(array $query, string $namespace, string $key, string $value): string
    {
        $filters = (array) ( $query[$namespace . '_filters'] ?? [] );
        unset($query[$namespace . '_page']);

        if ($value === '') {
            unset($filters[$key]);
        } else {
            $filters[$key] = $value;
        }

        if ($filters === []) {
            unset($query[$namespace . '_filters']);
        } else {
            $query[$namespace . '_filters'] = $filters;
        }

        $path = request()->getPathInfo();

        return $query === [] ? $path : $path . '?' . http_build_query($query);
    }
}
