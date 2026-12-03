<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Database\Entities\User;
use Throwable;

/**
 * Resolves equipped profile effects to image URLs and owns the equip logic.
 *
 * {@see User::getProfileEffect()} calls {@see resolveUrl()} for every rendered
 * profile card, so resolution is backed by a per-request map (one query loads the
 * whole — small — active catalogue, then it is served from memory) to avoid an N+1
 * as effects render across lists.
 */
final class ProfileEffectService
{
    /** @var array<int, array{url: string, layers: list<array<string, bool|int|string>>|null}>|null active effects only */
    private static ?array $map = null;

    /** The equipped effect's image URL, or null if the id is unknown/inactive. */
    public static function resolveUrl(int $effectId): ?string
    {
        return self::map()[$effectId]['url'] ?? null;
    }

    /**
     * Render spec of the effect's layers ({@see ProfileEffectLayers::spec()}), or null.
     *
     * @return list<array<string, int|bool|string>>|null
     */
    public static function resolveSpec(int $effectId): ?array
    {
        $row = self::map()[$effectId] ?? null;

        return $row === null ? null : ProfileEffectLayers::spec($row['layers'], $row['url']);
    }

    /** @return array<int, array{url: string, layers: list<array<string, bool|int|string>>|null}> */
    private static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        self::$map = [];

        try {
            foreach (ProfileEffect::query()->where('active', true)->fetchAll() as $effect) {
                $url = $effect->imageUrl();
                if ($url !== '') {
                    self::$map[$effect->id] = ['url' => $url, 'layers' => $effect->layers];
                }
            }
        } catch (Throwable) {
            self::$map = [];
        }

        return self::$map;
    }

    /** Drop the per-request cache (call after a catalogue mutation in the admin). */
    public static function flushCache(): void
    {
        self::$map = null;
    }

    /**
     * Every active effect is available: a shared cosmetic pool.
     *
     * @return list<ProfileEffect>
     */
    public static function equippableFor(User $user): array
    {
        return ProfileEffect::query()->where('active', true)->orderBy('name', 'ASC')->fetchAll();
    }
}
