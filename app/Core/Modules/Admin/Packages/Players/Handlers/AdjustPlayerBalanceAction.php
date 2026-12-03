<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\BalanceNotEnoughException;

/**
 * Give or take balance from the player page, applied under the wallet row lock so a payment that lands meanwhile is never overwritten.
 * Each change writes a TYPE_ADMIN ledger row carrying the reason.
 */
final class AdjustPlayerBalanceAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        if (!user()->canAdjustBalanceOf($user)) {
            return ActionResult::make()->toast(__('def.action_forbidden'), 'error');
        }

        $amount = round((float) str_replace(',', '.', (string) $ctx->input('amount', '')), 2);
        $reason = trim((string) $ctx->input('reason', ''));
        $errors = [];

        if ($amount <= 0 || $amount > 99_999_999.0) {
            $errors['amount'] = __('admin-players.modal.balance.amount_invalid');
        }
        if ($reason === '' || mb_strlen($reason) > 255) {
            $errors['reason'] = __('admin-players.modal.reason_required');
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $before = $user->balance;
        $delta = $ctx->input('direction') === 'take' ? -$amount : $amount;

        try {
            // The form's per-render nonce: a repeated post of the same form is a no-op.
            $applied = user()->adminChangeBalance($delta, $user, $reason, (string) $ctx->input('nonce', ''));
        } catch (BalanceNotEnoughException) {
            return ActionResult::make()->validationErrors([
                'amount' => __('admin-players.modal.balance.not_enough', ['balance' => number_format($before, 2)]),
            ]);
        }

        if (!$applied) {
            return ActionResult::make()->toast(__('admin-players.modal.balance.duplicate'), 'info');
        }

        return ActionResult::make()->toast(__('admin-players.modal.balance.done', [
            'before' => number_format($before, 2, '.', ' '),
            'after' => number_format($user->balance, 2, '.', ' '),
        ]), 'success');
    }
}
