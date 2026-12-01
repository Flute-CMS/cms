<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PaymentChargeback;
use Flute\Core\Modules\Payments\Services\ChargebackService;

/**
 * Lift the purchase block of the row's user (resolves all their open chargebacks).
 * A ban set by lk.chargeback_auto_ban is not lifted here — that stays a moderation call.
 */
final class UnblockPurchasesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        // `id` is the invoice the chargeback belongs to (invoice page, refunds list).
        $chargeback = PaymentChargeback::findOne(['invoice_id' => (int) $ctx->input('id')]);

        if (!$chargeback instanceof PaymentChargeback) {
            return ActionResult::make()->toast(__('admin-payment.chargebacks.not_found'), 'error');
        }

        // A blocked admin must not lift their own block.
        if (!user()->canAdjustBalanceOf($chargeback->user)) {
            return ActionResult::make()->toast(__('def.action_forbidden'), 'error');
        }

        app(ChargebackService::class)->unblock($chargeback->user, user()->getCurrentUser());

        return ActionResult::make()
            ->toast(__('admin-payment.chargebacks.unblocked'), 'success')
            ->reload('reversals-table')
            ->withDedicatedAudit();
    }
}
