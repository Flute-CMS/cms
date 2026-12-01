<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\Packages\Payment\Support\PromoSaver;
use Flute\Admin\Packages\Payment\Surfaces\PromoEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Update an existing promo code. Per-record authorization (IDOR gate) runs upstream in authorizeRecord; the trusted id is re-resolved and persisted via PromoSaver; closes the drawer and reloads the table.
 */
final class UpdatePromoCodeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $code = $id > 0 ? PromoCode::findByPK($id) : null;

        if ($code === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.promo_not_found'), 'error');
        }

        $errors = ( new PromoSaver() )->save($code, $ctx->all());

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        ( new PaymentAuditor() )->promoSaved($code, 'admin.payment.promo_updated');

        return ActionResult::make()
            ->toast(__('admin-payment.messages.promo_updated'), 'success')
            ->closeSurface(PromoEditSurface::ID)
            ->reload('promo-table')
            ->withDedicatedAudit();
    }
}
