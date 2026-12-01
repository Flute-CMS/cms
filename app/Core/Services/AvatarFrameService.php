<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\User;
use Throwable;

/**
 * Resolves equipped avatar frames to image URLs and owns the equip logic.
 *
 * {@see User::getAvatarFrame()} calls {@see resolveUrl()} for every rendered
 * avatar, so resolution is backed by a per-request map (one query loads the whole
 * — small — active catalogue, then it is served from memory) to avoid an N+1 as
 * frames render across lists.
 */
final class AvatarFrameService
{
    /** @var array<int, array{0: string, 1: string}>|null id => [image URL, kind], active frames only */
    private static ?array $map = null;

    /** The equipped frame's image URL, or null if the id is unknown, inactive or of another kind. */
    public static function resolveUrl(int $frameId, string $kind = AvatarFrame::KIND_AVATAR): ?string
    {
        $entry = self::map()[$frameId] ?? null;

        return $entry !== null && $entry[1] === $kind ? $entry[0] : null;
    }

    /** @return array<int, array{0: string, 1: string}> */
    private static function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        self::$map = [];

        try {
            foreach (AvatarFrame::query()->where('active', true)->fetchAll() as $frame) {
                $url = $frame->imageUrl();
                if ($url !== '') {
                    self::$map[$frame->id] = [$url, $frame->kind];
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
     * Active frames of one kind (avatar or profile), by name.
     *
     * @return list<AvatarFrame>
     */
    public static function equippableFor(User $user, string $kind = AvatarFrame::KIND_AVATAR): array
    {
        return AvatarFrame::query()->where('active', true)->where('kind', $kind)->orderBy('name', 'ASC')->fetchAll();
    }
}
