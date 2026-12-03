<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Cosmetics\Handlers;

use Flute\Admin\Packages\AvatarFrames\Support\CosmeticAdmin;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Services\CosmeticPackService;
use RuntimeException;

/** Bulk price: one price on every item seeded from a built-in pack. */
final class SetCosmeticPackPriceAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        try {
            $count = ( new CosmeticPackService() )->setPackPrice(
                (string) $ctx->input('packId'),
                CosmeticAdmin::parsePrice($ctx->input('price', 0)),
            );
        } catch (RuntimeException $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()->toast(__('admin-cosmetics.price.updated', [
            '%count%' => (string) $count,
        ]), 'success');
    }
}
