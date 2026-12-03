<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Stickers;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Support\RequestMemo;

/**
 * The site's sticker packs: who may use which, a sticker as a reaction key (`sticker_12`) and as a token in a
 * comment (`[sticker:12]`). Reads are one query per page, whatever the number of comments.
 */
final class StickerCatalog
{
    public const PERMISSION = 'admin.stickers';

    public const KEY_PREFIX = 'sticker_';

    public const TOKEN = '/\[sticker:([1-9][0-9]{0,9})\]/';

    public const MAX_PER_COMMENT = 3;

    private const MEMO = 'discussion.stickers';

    public static function keyOf(int $id): string
    {
        return self::KEY_PREFIX . $id;
    }

    public static function idOfKey(string $key): ?int
    {
        return preg_match('/\Asticker_([1-9][0-9]{0,9})\z/', $key, $m) === 1 ? (int) $m[1] : null;
    }

    public static function token(int $id): string
    {
        return '[sticker:' . $id . ']';
    }

    /** @return list<int> sticker ids a text names, in order, each once */
    public static function idsIn(string $text): array
    {
        preg_match_all(self::TOKEN, $text, $m);

        return array_values(array_unique(array_map(intval(...), $m[1])));
    }

    /** @return list<StickerPack> every pack, in the admin's order */
    public function packs(): array
    {
        return RequestMemo::remember(self::MEMO, 'packs', static fn(): array => array_values(
            StickerPack::query()->orderBy('position')->orderBy('id')->fetchAll(),
        ));
    }

    public function mayUse(?User $user, StickerPack $pack): bool
    {
        if ($user === null || !$pack->enabled) {
            return false;
        }
        $roles = array_map(intval(...), (array) ( $pack->roles ?? [] ));
        if ($roles === [] || $user->hasPermission('admin.boss')) {
            return true;
        }
        foreach ($user->roles as $role) {
            if (in_array($role->id, $roles, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<StickerPack> the packs the user may take stickers from */
    public function usablePacks(?User $user): array
    {
        return array_values(array_filter($this->packs(), fn(StickerPack $pack): bool => $this->mayUse($user, $pack)));
    }

    /** @return list<Sticker> */
    public function stickersOf(StickerPack $pack): array
    {
        return $this->grouped([$pack->id])[$pack->id] ?? [];
    }

    /**
     * @param list<int> $packIds
     * @return array<int, list<Sticker>> pack id => its stickers in order
     */
    public function grouped(array $packIds): array
    {
        $packIds = array_values(array_unique($packIds));
        if ($packIds === []) {
            return [];
        }
        $rows = Sticker::query()
            ->where('pack_id', 'IN', new Parameter($packIds))
            ->orderBy('position')
            ->orderBy('id')
            ->fetchAll();
        $out = array_fill_keys($packIds, []);
        foreach ($rows as $sticker) {
            $out[$sticker->packId][] = $sticker;
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     * @return array<int, Sticker> the stickers that still exist, by id
     */
    public function many(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $found = RequestMemo::many(
            self::MEMO,
            array_map(static fn(int $id): string => 's' . $id, $ids),
            static function (
                array $keys,
            ): array {
                $ids = array_map(static fn(int|string $key): int => (int) substr((string) $key, 1), $keys);
                $out = [];
                foreach (Sticker::query()->where('id', 'IN', new Parameter($ids))->fetchAll() as $sticker) {
                    $out['s' . $sticker->id] = $sticker;
                }

                return $out;
            },
        );
        $out = [];
        foreach ($found as $sticker) {
            if ($sticker instanceof Sticker) {
                $out[$sticker->id] = $sticker;
            }
        }

        return $out;
    }

    public function pack(int $id): ?StickerPack
    {
        foreach ($this->packs() as $pack) {
            if ($pack->id === $id) {
                return $pack;
            }
        }

        return null;
    }

    /** Whether the user may put this sticker into a comment or a reaction now. */
    public function usable(?User $user, int $stickerId): bool
    {
        $sticker = $this->many([$stickerId])[$stickerId] ?? null;
        $pack = $sticker === null ? null : $this->pack($sticker->packId);

        return $pack !== null && $this->mayUse($user, $pack);
    }

    /**
     * Stickers of a comment the author may put there; those an edited text already had stay even without access now.
     *
     * @param list<int> $kept
     * @throws DiscussionDenied `sticker`
     */
    public function assertUsableIn(User $author, string $body, array $kept = []): void
    {
        $ids = array_values(array_diff(self::idsIn($body), $kept));
        if ($ids === []) {
            return;
        }
        if (!config('discussion.editor.stickers', true) || count(self::idsIn($body)) > self::MAX_PER_COMMENT) {
            throw new DiscussionDenied('sticker');
        }
        foreach ($ids as $id) {
            if (!$this->usable($author, $id)) {
                throw new DiscussionDenied('sticker');
            }
        }
    }

    public static function changed(): void
    {
        RequestMemo::forget(self::MEMO);
    }
}
