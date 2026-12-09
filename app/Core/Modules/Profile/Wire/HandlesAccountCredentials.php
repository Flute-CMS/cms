<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\AccessChangedException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard;
use Throwable;

/**
 * Account-credential actions (login/email + password). The host provides validateInput() and sendPendingEmailConfirmation() via ResolvesProfileInput.
 */
trait HandlesAccountCredentials
{
    /**
     * Honors config('auth.registration.confirm_email') pending-email flow.
     */
    public function saveAccount(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        $errors = $this->validateInput(
            $context,
            [
                'login' => [
                    'required',
                    'regex:/^[\p{L}\p{N}._-]+$/u',
                    'min-str-len:' . config('auth.validation.login.min_length'),
                    'max-str-len:' . config('auth.validation.login.max_length'),
                    'unique:users,login,' . $user->id,
                ],
                'email' => [
                    'required',
                    'email',
                    'max-str-len:255',
                    'unique:users,email,' . $user->id,
                ],
            ],
            ['min-str-len' => __('validator.too_short')],
        );
        if ($errors !== null) {
            return $errors;
        }

        try {
            $newEmail = (string) $context->input('email');
            $emailChanged = $newEmail !== '' && $newEmail !== $user->email;

            // Changing the email is an account-takeover pivot (email → password
            // reset), so a live session alone is not enough — re-verify the
            // password when the account has one.
            if ($emailChanged && empty($user->password) && !app(ElevationService::class)->passes()) {
                return ActionResult::make()->validationErrors([
                    'email' => __('profile.edit.main.change_password.social_reauth_required'),
                ]);
            }

            if ($emailChanged && !empty($user->password)) {
                $refused = $this->refuseCurrentPassword($context, (int) $user->id, (string) $user->password);
                if ($refused !== null) {
                    return $refused;
                }
            }

            $user->login = (string) $context->input('login');

            if ($emailChanged) {
                if (config('auth.registration.confirm_email')) {
                    $user->pendingEmail = $newEmail;
                } else {
                    $user->email = $newEmail;
                }
            }

            user()->updateUser($user);

            ( new UserAuditRecorder() )->accountUpdated($user, $emailChanged);

            if ($emailChanged && config('auth.registration.confirm_email')) {
                $this->sendPendingEmailConfirmation($user, $newEmail);

                return ActionResult::make()
                    ->toast(__('profile.edit.main.basic_information.email_confirmation_sent'))
                    ->withDedicatedAudit();
            }

            return ActionResult::make()
                ->toast(__('profile.edit.main.basic_information.save_changes_success'))
                ->withDedicatedAudit();
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->validationErrors(['login' => __('def.unknown_error')]);
        }
    }

    /** Only this action drops a change still waiting for confirmation: saving the form with the current address keeps it. */
    public function cancelPendingEmail(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        if (!empty($user->pendingEmail)) {
            $user->pendingEmail = null;
            user()->updateUser($user);
            // The link mailed to the dropped address would otherwise pass as a sign-up confirmation.
            auth()->revokeVerificationTokens($user);
            ( new UserAuditRecorder() )->accountUpdated($user, false);
        }

        return ActionResult::make()
            ->toast(__('profile.edit.main.basic_information.pending_email_cancelled'))
            ->reload('profile-pending-email')
            ->withDedicatedAudit();
    }

    /**
     * The current password is verified once the account has one.
     */
    public function savePassword(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        if (empty($user->login) || empty($user->email)) {
            return ActionResult::make()->toast(
                __('profile.edit.main.change_password.login_and_email_required'),
                'error',
            );
        }

        $requiresCurrentPassword = !empty($user->password);

        $rules = [
            'new_password' => [
                'required',
                'confirmed',
                'min-str-len:' . config('auth.validation.password.min_length'),
                'max-str-len:' . config('auth.validation.password.max_length'),
            ],
            'new_password_confirmation' => 'required|string',
        ];

        if ($requiresCurrentPassword) {
            $rules['current_password'] = 'required|string';
        } elseif (!app(ElevationService::class)->passes()) {
            return ActionResult::make()->validationErrors([
                'new_password' => __('profile.edit.main.change_password.social_reauth_required'),
            ]);
        }

        $errors = $this->validateInput($context, $rules, [
            'new_password.confirmed' => __('profile.edit.main.change_password.passwords_do_not_match'),
            'min-str-len' => __('validator.too_short'),
        ]);
        if ($errors !== null) {
            return $errors;
        }

        if ($requiresCurrentPassword) {
            $refused = $this->refuseCurrentPassword($context, (int) $user->id, (string) $user->password);
            if ($refused !== null) {
                return $refused;
            }
        }

        [$previous, $previousAt] = [$user->password, $user->password_updated_at];

        try {
            $user->setPassword((string) $context->input('new_password'));
            auth()->claimCredentialChange($user, static fn() => user()->updateUser($user));

            auth()->revokeSignIns($user, keepThisSession: true);

            // Restamp this session's fingerprint, or the password check logs it out too.
            session()->set('pwd_fp', AuthenticationService::passwordFingerprint((string) $user->password));

            ( new UserAuditRecorder() )->passwordChanged($user);

            if (function_exists('notify')) {
                notify('core.password_changed', $user, ['time' => date('d.m.Y H:i')]);
            }

            return ActionResult::make()
                ->toast(__('profile.edit.main.change_password.save_changes_success'))
                ->withDedicatedAudit();
        } catch (AccessChangedException) {
            [$user->password, $user->password_updated_at] = [$previous, $previousAt];

            return ActionResult::make()->validationErrors([
                'new_password' => __('profile.edit.main.change_password.changed_elsewhere'),
            ]);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->validationErrors(['new_password' => __('def.unknown_error')]);
        }
    }

    /** Null when the posted current password is right. */
    private function refuseCurrentPassword(PageContext $context, int $userId, string $passwordHash): ?ActionResult
    {
        try {
            $matches = app(CurrentPasswordGuard::class)->verify(
                $userId,
                $passwordHash,
                (string) $context->input('current_password'),
                CurrentPasswordGuard::sessionSource(session()->getId()),
                (string) request()->getClientIp(),
            );
        } catch (TooManyRequestsException) {
            return ActionResult::make()->toast(__('auth.too_many_requests'), 'error');
        }

        if ($matches) {
            return null;
        }

        return ActionResult::make()->validationErrors([
            'current_password' => __('profile.edit.main.change_password.current_password_incorrect'),
        ]);
    }
}
