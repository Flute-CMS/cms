<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Public wire surface for the top-up / payment-init flow.
 *
 * Addressed as `?_surface=payments.topup`. Only the named actions below are reachable from a `?_action=` string; there is no arbitrary-method dispatch:
 *
 *   purchase  -> {@see PurchaseAction}      (creates invoice, redirects)  HIGH-RISK
 *   promo     -> {@see ValidatePromoAction} (validates a promo code)
 *   recalc    -> {@see RecalcAction}        (server-trusted receipt recompute)
 *   recipient -> {@see ResolveRecipientAction} (masked preview of a guest's recipient)
 *
 * authorize() requires an authenticated user, or a guest when `lk.guest_topup`
 * is on and a recipient resolver exists (see {@see PaymentRecipients}). Per-action permissions are re-checked by the ActionExecutor.
 *
 * Registered by {@see PaymentWireServiceProvider}. CSRF/throttle via web on /wire;
 * handlers also run throttle('lk_purchase') / throttle('lk_validate_promo').
 */
final class PaymentWireSurface implements WireSurface
{
    public const ID = 'payments.topup';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        // Logged-in users only — same guard as the `auth` middleware on /lk.
        // user() is the namespaced helper in tests and the global one at runtime.
        if (!function_exists(__NAMESPACE__ . '\\user') && !function_exists('user')) {
            return false;
        }

        if (user()->isLoggedIn()) {
            return true;
        }

        // Guests may top up an account they name by identifier, only when the
        // owner turned it on and at least one recipient resolver is registered.
        return (bool) config('lk.guest_topup', false) && app(PaymentRecipients::class)->guestEnabled();
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('purchase')->handler(PurchaseAction::class))
            ->register(ActionDescriptor::make('promo')->handler(ValidatePromoAction::class))
            ->register(ActionDescriptor::make('recalc')->handler(RecalcAction::class))
            ->register(ActionDescriptor::make('recipient')->handler(ResolveRecipientAction::class));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        // The top-up surface has no server-rendered partials beyond the page
        // itself; the receipt is recomputed via the `recalc` action event.
        return null;
    }
}
