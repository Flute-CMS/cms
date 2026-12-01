<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Handlers;

use Flute\Admin\Packages\Stickers\Support\PackCard;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerFiles;
use Flute\Core\Discussion\Stickers\StickerPacks;
use Flute\Core\Wire\WireUpload;

final class UploadStickersAction
{
    public const TYPES = ['image/png', 'image/webp', 'image/gif'];

    private const MAX_FILES = 50;
    private const T = 'admin-stickers.upload.';

    public function __construct(
        private readonly StickerPacks $packs,
    ) {
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $pack = StickerPack::findByPK((int) $ctx->input('pack'));
        if (!$pack instanceof StickerPack) {
            return ActionResult::make()->toast(__('admin-stickers.messages.pack_gone'), 'error');
        }

        $files = [];
        $refused = [];
        for ($n = 0; $n < self::MAX_FILES; $n++) {
            [$file, $why] = WireUpload::take($ctx, 'files.' . $n, StickerFiles::MAX_MB * 1024 * 1024, self::TYPES);
            if ($file !== null) {
                $files[] = $file;
            } elseif ($why !== null) {
                $refused[] = $why;
            } else {
                break;
            }
        }
        if ($files === [] && $refused === []) {
            // Nothing arrived: no file was picked, or the request was over the server's post size limit.
            return ActionResult::make()->toast(__(self::T . 'nothing'), 'error');
        }

        [$added, $codes] = $files !== [] ? $this->packs->add($pack, ...$files) : [[], []];
        foreach ($codes as $code) {
            $refused[] = __(self::T . 'refused.' . $code, [
                ':mb' => StickerFiles::MAX_MB,
                ':max' => StickerPacks::MAX_PER_PACK,
            ]);
        }

        $result = ActionResult::make()->toast(self::summary(count($added), $refused), match (true) {
            $refused === [] => 'success',
            $added === [] => 'error',
            default => 'warning',
        });

        return $added === []
            ? $result
            : $result->reload(PackCard::gridId($pack->id))->reload(PackCard::metaId($pack->id));
    }

    /** @param list<string> $refused */
    private static function summary(int $added, array $refused): string
    {
        $parts = [];
        if ($added > 0) {
            $parts[] = trans_choice(self::T . 'added', $added);
        }
        if ($refused !== []) {
            $parts[] =
                trans_choice(self::T . 'refused_count', count($refused)) . ': ' . implode('; ', array_unique($refused));
        }

        return implode(' ', $parts);
    }
}
