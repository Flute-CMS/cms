<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Stickers;

use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Exceptions\StickerRejected;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The admin's changes to packs and stickers. A deleted sticker takes its files and the reactions set with it;
 * a comment that showed it shows that it is gone.
 */
final class StickerPacks
{
    public const MAX_TITLE = 64;
    public const MAX_PER_PACK = 200;

    public function __construct(
        private readonly StickerFiles $files,
    ) {
    }

    /** @param list<int> $roles */
    public function create(string $title, array $roles = []): StickerPack
    {
        $pack = new StickerPack();
        $pack->position = StickerPack::query()->count();
        $this->fill($pack, $title, $roles, true);

        return $pack;
    }

    /** @param list<int> $roles */
    public function update(StickerPack $pack, string $title, array $roles, bool $enabled): void
    {
        $this->fill($pack, $title, $roles, $enabled);
    }

    public function delete(StickerPack $pack): void
    {
        foreach (Sticker::query()->where('pack_id', $pack->id)->fetchAll() as $sticker) {
            $this->deleteSticker($sticker);
        }
        $pack->delete();
        StickerCatalog::changed();
    }

    /**
     * Moves a pack or a sticker one place up (-1) or down (+1) among its siblings.
     *
     * @param list<StickerPack|Sticker> $siblings in their current order
     */
    public function move(array $siblings, StickerPack|Sticker $item, int $by): void
    {
        $order = array_values($siblings);
        $at = array_search($item, $order, true);
        $to = $at === false ? false : $at + ( $by < 0 ? -1 : 1 );
        if ($to === false || $to < 0 || $to >= count($order)) {
            return;
        }
        [$order[$at], $order[$to]] = [$order[$to], $order[$at]];
        foreach ($order as $position => $sibling) {
            if ($sibling->position !== $position) {
                $sibling->position = $position;
                $sibling->save();
            }
        }
        StickerCatalog::changed();
    }

    /**
     * @return array{0: list<Sticker>, 1: list<string>} the stickers taken, and the reason codes of the files refused
     */
    public function add(StickerPack $pack, UploadedFile ...$uploads): array
    {
        $next = Sticker::query()->where('pack_id', $pack->id)->count();
        $added = [];
        $refused = [];
        foreach ($uploads as $upload) {
            if ($next >= self::MAX_PER_PACK) {
                $refused[] = 'full';

                continue;
            }
            try {
                $stored = $this->files->fromUpload($upload);
            } catch (StickerRejected $e) {
                $refused[] = $e->getMessage();

                continue;
            }
            $sticker = new Sticker();
            $sticker->packId = $pack->id;
            $sticker->kind = $stored['kind'];
            $sticker->file = $stored['file'];
            $sticker->still = $stored['still'];
            $sticker->position = $next++;
            $sticker->save();
            $added[] = $sticker;
        }
        StickerCatalog::changed();

        return [$added, $refused];
    }

    public function describe(Sticker $sticker, string $emoji): void
    {
        $sticker->emoji = mb_substr(trim($emoji), 0, 32);
        $sticker->save();
        StickerCatalog::changed();
    }

    public function deleteSticker(Sticker $sticker): void
    {
        db()->delete('reactions')->where('key', StickerCatalog::keyOf($sticker->id))->run();
        $this->files->remove($sticker);
        $sticker->delete();
        StickerCatalog::changed();
    }

    /** @param list<int> $roles */
    private function fill(StickerPack $pack, string $title, array $roles, bool $enabled): void
    {
        $title = mb_substr(trim($title), 0, self::MAX_TITLE);
        $pack->title = $title !== '' ? $title : (string) __('discussion.sticker.pack');
        $pack->roles = array_values(array_unique(array_filter(
            array_map(intval(...), $roles),
            static fn(int $id): bool => $id > 0,
        )));
        $pack->enabled = $enabled;
        $pack->save();
        StickerCatalog::changed();
    }
}
