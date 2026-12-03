<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\Packages\Payment\Support\PromoSaver;
use Flute\Admin\Packages\Payment\Surfaces\PromoCreateSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Create a new promo code from the create modal, validated via PromoSaver; closes the modal and reloads the promo table fragment.
 * No record gate (a new record has no id); the descriptor enforces the page-level admin.payments permission.
 */
final class SavePromoCodeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $code = new PromoCode();
        $errors = ( new PromoSaver() )->save($code, $ctx->all());

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        ( new PaymentAuditor() )->promoSaved($code, 'admin.payment.promo_created');

        return ActionResult::make()
            ->toast(__('admin-payment.messages.promo_added'), 'success')
            ->closeSurface(PromoCreateSurface::ID)
            ->reload('promo-table')
            ->withDedicatedAudit();
    }
}
