<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Surfaces\PromoCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Open the empty create-promo-code modal via the lazy surface endpoint.
 */
final class OpenCreatePromoCodeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        return ActionResult::make()->openSurface(PromoCreateSurface::ID, [
            'type' => 'modal',
            'width' => 'md',
            'url' => (string) url('/admin/ui/surface?_surface=' . PromoCreateSurface::ID),
        ]);
    }
}
