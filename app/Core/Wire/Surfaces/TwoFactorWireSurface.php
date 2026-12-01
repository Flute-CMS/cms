<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Surfaces;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Wire\Contracts\WireSurface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Profile 2FA surface (high risk): setting it up needs a confirmed sign-in; disable and regenerate need explicit confirmation plus a current TOTP or recovery code.
 */
final class TwoFactorWireSurface implements WireSurface
{
    public const SURFACE_ID = 'profile.two-factor';

    public const FRAGMENT_ID = 'two-factor';

    public const VIEW = 'flute::components.profile-tabs.edit.two-factor';

    public function __construct(
        private readonly TwoFactorService $twoFactorService,
        private readonly SessionInterface $session,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    /**
     * Only an authenticated user may touch this surface; handlers take the user from the session, never from input.
     */
    public function authorize(PageContext $context): bool
    {
        return $this->currentUser() !== null;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            // A factor set up from a session alone would let that session confirm itself: the owner proves themselves first, on both steps.
            ->register(ActionDescriptor::make('startSetup')
                ->requiresElevation()
                ->handler(fn(PageContext $ctx) => $this->startSetup($ctx)))
            ->register(ActionDescriptor::make('cancelSetup')->handler(fn(PageContext $ctx) => $this->cancelSetup($ctx)))
            ->register(ActionDescriptor::make('confirmSetup')
                ->requiresElevation()
                ->handler(fn(PageContext $ctx) => $this->confirmSetup($ctx)))
            ->register(ActionDescriptor::make('closeRecoveryCodes')->handler(
                fn(PageContext $ctx) => $this->closeRecoveryCodes($ctx),
            ))
            ->register(ActionDescriptor::make('regenerateRecoveryCodes')->handler(
                fn(PageContext $ctx) => $this->regenerateRecoveryCodes($ctx),
            ))
            ->register(ActionDescriptor::make('disable')->handler(fn(PageContext $ctx) => $this->disable($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId !== self::FRAGMENT_ID) {
            return null;
        }

        $user = $this->currentUser();
        if ($user === null) {
            return null;
        }

        return $this->renderPanel($user);
    }

    public function startSetup(PageContext $context): ActionResult
    {
        $user = $this->currentUser();
        if ($user === null || $user->hasTwoFactorEnabled()) {
            return $this->reload();
        }

        $tempSecret = $this->twoFactorService->generateSecretKey();
        $tempRecoveryCodes = $this->twoFactorService->generateRecoveryCodes();

        $this->session->set('2fa_temp_secret', $tempSecret);
        $this->session->set('2fa_temp_codes', $tempRecoveryCodes);
        $this->session->set('2fa_setup_active', true);

        return $this->reload();
    }

    public function cancelSetup(PageContext $context): ActionResult
    {
        $this->clearSession();

        return $this->reload();
    }

    public function confirmSetup(PageContext $context): ActionResult
    {
        $user = $this->currentUser();
        // Replacing a live secret would strip the second factor without its code.
        if ($user === null || $user->hasTwoFactorEnabled()) {
            return $this->reload();
        }

        $tempSecret = $this->session->get('2fa_temp_secret');
        $tempRecoveryCodes = $this->session->get('2fa_temp_codes');

        if (!$tempSecret || !$tempRecoveryCodes) {
            $this->clearSession();

            return $this->reload();
        }

        $code = $context->input('verificationCode');

        // Same contract: required|string|min-str-len:6|max-str-len:6.
        if (!$this->isSixCharCode($code)) {
            return ActionResult::make()->validationErrors([
                'verificationCode' => __('auth.two_factor.invalid_code'),
            ]);
        }

        if (!$this->twoFactorService->verifyCodeWithSecret((string) $tempSecret, (string) $code)) {
            return ActionResult::make()->validationErrors([
                'verificationCode' => __('auth.two_factor.invalid_code'),
            ]);
        }

        try {
            $this->twoFactorService->enableForUser($user, (string) $tempSecret, (array) $tempRecoveryCodes);
        } catch (\RuntimeException) {
            return ActionResult::make()->validationErrors([
                'verificationCode' => __('def.unknown_error'),
            ]);
        }

        ( new UserAuditRecorder() )->twoFactorEnabled($user);
        $this->session->set(ElevationService::FRESH_FACTOR_KEY, $user->id);

        $this->session->remove('2fa_temp_secret');
        $this->session->remove('2fa_setup_active');
        $this->session->set('2fa_show_recovery', true);

        return $this->reload()->toast(__('auth.two_factor.enabled_success'), 'success')->withDedicatedAudit();
    }

    public function closeRecoveryCodes(PageContext $context): ActionResult
    {
        $this->clearSession();

        return $this->reload();
    }

    public function regenerateRecoveryCodes(PageContext $context): ActionResult
    {
        $user = $this->currentUser();
        if ($user === null || !$user->hasTwoFactorEnabled()) {
            return $this->reload();
        }

        if (!$this->hasValidCode($user, $context)) {
            return $this->invalidCode();
        }

        $newCodes = $this->twoFactorService->generateRecoveryCodes();
        $user->two_factor_recovery_codes = json_encode(
            $this->twoFactorService->hashRecoveryCodes($newCodes),
            JSON_THROW_ON_ERROR,
        );
        transaction($user)->run();

        ( new UserAuditRecorder() )->twoFactorRecoveryRegenerated($user);

        $this->session->set('2fa_temp_codes', $newCodes);
        $this->session->set('2fa_show_recovery', true);

        return $this->reload()->toast(__('auth.two_factor.recovery_codes'), 'success')->withDedicatedAudit();
    }

    public function disable(PageContext $context): ActionResult
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->reload();
        }

        // Client opens a confirm dialog then re-dispatches with confirmed=1.
        // Server never tears down 2FA without that explicit confirmation.
        if (!$this->isConfirmed($context)) {
            return ActionResult::make()->event('flute:confirm', [
                'actionKey' => 'disable_2fa_confirmation',
                'surface' => self::SURFACE_ID,
                'action' => 'disable',
                'message' => __('auth.two_factor.confirm_disable'),
                'type' => 'warning',
                'confirmText' => __('auth.two_factor.disable'),
                'cancelText' => __('def.cancel'),
            ]);
        }

        // A hijacked session alone must not strip the second factor.
        if ($user->hasTwoFactorEnabled() && !$this->hasValidCode($user, $context)) {
            return $this->invalidCode();
        }

        $this->twoFactorService->disableForUser($user);
        ( new UserAuditRecorder() )->twoFactorDisabled($user);
        $this->clearSession();

        return $this->reload()->toast(__('auth.two_factor.disabled_success'), 'success')->withDedicatedAudit();
    }

    /** required|string|min-str-len:6|max-str-len:6 */
    public function isSixCharCode(mixed $code): bool
    {
        return is_string($code) && mb_strlen($code) === 6;
    }

    /** Current TOTP code, or a recovery code (consumed), from the `code` input. */
    private function hasValidCode(User $user, PageContext $context): bool
    {
        $code = $context->input('code');

        if (!is_string($code) || ( $code = trim($code) ) === '') {
            return false;
        }

        // Per-account budget: without it a hijacked session could walk the
        // 6-digit TOTP space against disable/regenerate at the route throttle rate.
        if (function_exists(__NAMESPACE__ . '\\throttler') || function_exists('throttler')) {
            try {
                throttler()->throttle(['action' => '2fa_manage', 'subject' => (string) $user->id], 5, 300, 2);
            } catch (TooManyRequestsException) {
                return false;
            }
        }

        return (
            $this->twoFactorService->verifyCode($user, $code)
            || $this->twoFactorService->verifyRecoveryCode($user, strtoupper($code))
        );
    }

    private function invalidCode(): ActionResult
    {
        return $this->reload()->toast(__('auth.two_factor.invalid_code'), 'error');
    }

    private function isConfirmed(PageContext $context): bool
    {
        $confirmed = $context->input('confirmed');

        return $confirmed === '1' || $confirmed === 1 || $confirmed === true || $confirmed === 'true';
    }

    private function reload(): ActionResult
    {
        return ActionResult::make()->reload(self::FRAGMENT_ID);
    }

    private function renderPanel(User $user): string
    {
        $isEnabled = $user->hasTwoFactorEnabled();
        $tempSecret = $this->session->get('2fa_temp_secret');
        $tempRecoveryCodes = $this->session->get('2fa_temp_codes');
        $showSetup = (bool) $this->session->get('2fa_setup_active', false);
        $showRecoveryCodes = (bool) $this->session->get('2fa_show_recovery', false);

        return (string) view(self::VIEW, [
            'user' => $user,
            'isEnabled' => $isEnabled,
            'native' => true,
            'showSetup' => $showSetup && $tempSecret,
            'tempSecret' => $tempSecret,
            'tempRecoveryCodes' => $tempRecoveryCodes,
            'showRecoveryCodes' => $showRecoveryCodes && $tempRecoveryCodes,
            'qrCodeUri' => $tempSecret ? $this->twoFactorService->getQrCodeUri($user, (string) $tempSecret) : null,
            'verificationCode' => null,
        ]);
    }

    private function clearSession(): void
    {
        $this->session->remove('2fa_temp_secret');
        $this->session->remove('2fa_temp_codes');
        $this->session->remove('2fa_setup_active');
        $this->session->remove('2fa_show_recovery');
    }

    private function currentUser(): ?User
    {
        // Guard the namespaced user() too: PHP resolves it namespace-first, so unit tests can stub it.
        if (!function_exists(__NAMESPACE__ . '\\user') && !function_exists('user')) {
            return null;
        }

        $user = user()->getCurrentUser();

        return $user instanceof User ? $user : null;
    }
}
