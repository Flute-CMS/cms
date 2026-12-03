<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Handlers;

use Flute\Admin\Packages\Payment\Pages\GatewayAddPage;
use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;

/**
 * Wizard step 'Provider' for cards that need no install: an installed driver, the saved gateway, or a paid module.
 */
final class PickProviderAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        [$kind, $key] = array_pad(explode(':', (string) $ctx->input('provider'), 2), 2, '');

        $next = match (true) {
            $kind === 'resume' && GatewayAddDraft::gateway() !== null => GatewayAddPage::stepUrl('keys'),
            $kind === 'driver' && GatewayAddDraft::allowsDriver($key) => GatewayAddPage::stepUrl('currency')
                . '&driver='
                . rawurlencode($key),
            $kind === 'module' && self::isPaidModule($key) => (string) url('/admin/marketplace/' . rawurlencode($key)),
            default => null,
        };

        return (
            $next === null
                ? ActionResult::make()->validationErrors(['_form' => __('admin-payment.wizard.provider.pick_one')])
                : ActionResult::make()->location($next)
        );
    }

    private static function isPaidModule(string $key): bool
    {
        foreach (PaymentProviders::modules() as $module) {
            if ($module['source'] === 'market' && $module['status'] === 'paid' && $module['key'] === $key) {
                return true;
            }
        }

        return false;
    }
}
