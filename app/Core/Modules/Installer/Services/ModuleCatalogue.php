<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

/** What the wizard offers of the platform's catalogue: the free, unencrypted modules made for the site's game. */
final class ModuleCatalogue
{
    /** Starter key → the platform's game code, where they differ. */
    private const GAMES = ['gmod' => 'garrys-mod'];

    /**
     * @param mixed $items catalogue entries as the platform sent them
     * @return list<array{slug: string, name: string, text: string, image: string, recommended: bool}>
     */
    public static function free(mixed $items, string $starter): array
    {
        $game = self::GAMES[$starter] ?? $starter;
        $found = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $product = is_array($item) && is_array($item['product'] ?? null) ? $item['product'] : [];
            $slug = is_string($product['slug'] ?? null) ? $product['slug'] : '';
            $games = is_array($item['games'] ?? null) ? $item['games'] : [];

            if (
                preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $slug) !== 1
                || !empty($product['license_required'])
                || !empty($product['ioncube_enabled'])
                || (int) ( $item['price_cents'] ?? 0 ) > 0
                || $games !== [] && !in_array($game, $games, true)
            ) {
                continue;
            }

            $icon = $product['icon_url'] ?? null;
            $found[] = [
                'installs' => (int) ( $item['installs_count'] ?? 0 ),
                'row' => [
                    'slug' => $slug,
                    'name' => (string) ( $product['name'] ?? $slug ),
                    'text' => mb_substr(trim(strip_tags((string) ( $product['description'] ?? '' ))), 0, 140),
                    'image' => is_string($icon) && preg_match('#^https?://#', $icon) === 1 ? $icon : '',
                    'recommended' => false,
                ],
            ];
        }

        usort($found, static fn(array $a, array $b): int => $b['installs'] <=> $a['installs']);

        return array_column($found, 'row');
    }
}
