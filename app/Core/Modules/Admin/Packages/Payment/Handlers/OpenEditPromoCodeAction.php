<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Surfaces\PromoEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PromoCode;

/** SurfaceController re-resolves and re-authorizes the id before rendering; the id passed here is a nav hint only (IDOR guard upstream). */
final class OpenEditPromoCodeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $code = $id > 0 ? PromoCode::findByPK($id) : null;

        if ($code === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.promo_not_found'), 'error');
        }

        return ActionResult::make()->openSurface(PromoEditSurface::ID, [
            'type' => 'modal',
            'width' => 'md',
            'url' => (string) url('/admin/ui/surface?_surface=' . PromoEditSurface::ID . '&id=' . $code->id),
        ]);
    }
}
