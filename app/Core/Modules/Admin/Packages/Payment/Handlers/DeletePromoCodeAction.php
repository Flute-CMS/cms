<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Support\PaymentAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PromoCode;

final class DeletePromoCodeAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $code = $id > 0 ? PromoCode::findByPK($id) : null;

        if ($code === null) {
            return ActionResult::make()->toast(__('admin-payment.messages.promo_not_found'), 'error');
        }

        ( new PaymentAuditor() )->promoDeleted($code);

        $code->delete();

        return ActionResult::make()
            ->toast(__('admin-payment.messages.promo_deleted'), 'success')
            ->reload('promo-table')
            ->withDedicatedAudit();
    }
}
