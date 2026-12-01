<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Mail\EmailTemplateCatalog;
use Throwable;

/**
 * Request validation, confirm handshake and pending-email helpers of the profile-edit surface; kept in its namespace so the unqualified helpers resolve.
 */
trait ResolvesProfileInput
{
    /**
     * Run a rule set against the context input. Returns an ActionResult carrying
     * the validation errors (and marked not-ok) on failure, or null on success.
     *
     * @param array<string, mixed>  $rules
     * @param array<string, string> $messages
     */
    private function validateInput(PageContext $context, array $rules, array $messages = []): ?ActionResult
    {
        $validator = app(\Flute\Core\Validator\FluteValidator::class);

        if ($validator->validate($context->all(), $rules, $messages)) {
            return null;
        }

        return ActionResult::make()->validationErrors($validator->getErrors()->toArray());
    }

    private function isConfirmed(PageContext $context, string $actionKey): bool
    {
        $raw = $context->input('confirmed_action', '');
        $confirmed = is_string($raw) ? explode(',', $raw) : (array) $raw;

        return in_array($actionKey, $confirmed, true);
    }

    private function sendPendingEmailConfirmation(User $user, string $newEmail): void
    {
        try {
            // A token still out for the old address would otherwise confirm this one on /confirm-email.
            auth()->revokeVerificationTokens($user);
            $verificationToken = auth()->createVerificationToken($user, $newEmail)->rawToken;
            email()->sendTemplate(
                $newEmail,
                EmailTemplateCatalog::EMAIL_CONFIRMATION,
                [
                    'url' => url('confirm-email/' . $verificationToken),
                    'name' => $user->name,
                ],
                $user->locale,
            );
        } catch (Throwable $e) {
            logs()->warning('Failed to send pending email confirmation: ' . $e->getMessage());
        }
    }
}
