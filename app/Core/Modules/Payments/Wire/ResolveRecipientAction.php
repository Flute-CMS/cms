<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Payments\Exceptions\PaymentRecipientException;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Throwable;

/**
 * Masked name and avatar of a top-up recipient, or one reason string; the purchase resolves the recipient again.
 */
final class ResolveRecipientAction
{
    public function __construct(
        private readonly PaymentRecipients $recipients,
    ) {
    }

    public function __invoke(PageContext $context): ActionResult
    {
        throttle('lk_recipient', 20, 60, 10);

        $type = is_string($context->input('recipientType')) ? $context->input('recipientType') : '';
        $input = is_string($context->input('recipient')) ? $context->input('recipient') : '';

        try {
            $match = $this->recipients->resolve($type, $input);

            return ActionResult::make()->event('flute:lk.recipient', ['found' => true]
            + PaymentRecipients::preview($match['user']));
        } catch (PaymentRecipientException $e) {
            return ActionResult::make()->event('flute:lk.recipient', ['found' => false, 'message' => $e->getMessage()]);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->event('flute:lk.recipient', [
                'found' => false,
                'message' => __('def.unknown_error'),
            ]);
        }
    }
}
