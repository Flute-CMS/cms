<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\PaymentGateway;

/** The order of the methods in the top-up window, dragged by the owner: positions 1…n, unlisted rows keep theirs. */
final class SaveGatewayOrderAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $nodes = json_decode((string) $ctx->input('sortable', ''), true);
        if (!is_array($nodes)) {
            return ActionResult::make()->toast(__('admin-payment.messages.order_invalid'), 'error');
        }

        $auth = app(AdminAuthorization::class);
        $position = 0;
        $order = [];
        foreach ($nodes as $node) {
            $gateway = is_array($node) && is_numeric($node['id'] ?? null)
                ? PaymentGateway::findByPK((int) $node['id'])
                : null;
            if ($gateway === null || !$auth->allowsRecord($gateway, 'payment-gateways.update', 'admin.payments')) {
                continue;
            }
            $gateway->position = ++$position;
            $gateway->saveOrFail();
            $order[] = $gateway->adapter;
        }

        ( new AdminAuditRecorder() )->record('admin.payment.gateways_reordered', 'payment.gateway', null, [
            'order' => $order,
        ]);

        cache()->delete('flute.payment_gateways');
        cache()->delete('flute.currencies');

        return ActionResult::make()->toast(__('admin-payment.messages.order_saved'), 'success')->withDedicatedAudit();
    }
}
