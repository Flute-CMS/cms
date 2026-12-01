<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Services\CaptchaService;
use Flute\Core\Wire\Contracts\SignInSurface;
use Throwable;

/**
 * Password-reset request surface (security-critical).
 * Guards: validator; captcha 'password_reset'; UserNotFoundException no-op;
 * constant-time ≥3.0s floor (anti-enumeration). CSRF/throttle via web on /wire.
 */
final class PasswordResetSurface implements SignInSurface
{
    public const ID = 'auth.password-reset';

    public function id(): string
    {
        return self::ID;
    }

    /**
     * /forgot-password and /reset/{token} are only registered when this holds;
     * the /wire actions behind them must obey the same switch.
     */
    public static function featureEnabled(): bool
    {
        return (bool) config('app.auth_enabled', true) && (bool) config('auth.reset_password', false);
    }

    public function authorize(PageContext $context): bool
    {
        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('reset')->handler(
            fn(PageContext $ctx) => $this->reset($ctx),
        ));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        // No server-pushed fragments: the client swaps to the success state via
        // the flute:component.replace operation emitted on success.
        return null;
    }

    private function reset(PageContext $context): ActionResult
    {
        if (!self::featureEnabled()) {
            throw new ActionUnauthorizedException('reset');
        }

        $loginOrEmail = $this->stringInput($context, 'loginOrEmail');

        $validation = Honeypot::isTripped($context)
            ? ['loginOrEmail' => [__('validator.invalid', ['attribute' => 'loginOrEmail'])]]
            : $this->validator($loginOrEmail);
        if ($validation !== null) {
            return ActionResult::make()->validationErrors($validation);
        }

        $captchaError = $this->validateCaptcha($context);
        if ($captchaError !== null) {
            return ActionResult::make()->toast($captchaError, 'error');
        }

        $startTime = microtime(true);

        try {
            auth()->resetPassword($loginOrEmail);
        } catch (UserNotFoundException $e) {
            // @mago-expect lint:no-empty-catch-clause
            // Unknown login/email MUST match known response (anti user-enumeration).
        } catch (TooManyRequestsException $e) {
            return ActionResult::make()->toast(__('auth.too_many_requests'), 'error');
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast(is_debug() ? $e->getMessage() : __('def.unknown_error'), 'error');
        }

        // Constant-time floor — anti user-enumeration.
        $elapsed = microtime(true) - $startTime;
        $minTime = 3.0;
        if ($elapsed < $minTime) {
            usleep((int) ( ( $minTime - $elapsed ) * 1_000_000 ));
        }

        ( new AdminAuditRecorder() )->record('auth.password_reset_requested', 'auth', null);

        return ActionResult::make()
            ->replace(
                '[data-wire-fragment="reset-card"]',
                (string) view('flute::components.reset.reset-native', ['success' => true, 'loginOrEmail' => '']),
            )
            ->withDedicatedAudit();
    }

    /**
     * @return array<string, string[]>|null validation errors keyed by field, or null when valid
     */
    private function validator(?string $loginOrEmail): ?array
    {
        $result = validator()->validate([
            'loginOrEmail' => $loginOrEmail,
        ], [
            'loginOrEmail' => [
                'required',
                'regex:/^([a-zA-Z0-9._%-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,4})|([a-zA-Z0-9._-]+)$/',
            ],
        ]);

        if ($result) {
            return null;
        }

        return ['loginOrEmail' => [__('validator.invalid', ['attribute' => 'loginOrEmail'])]];
    }

    /**
     * @return string|null an error message to toast, or null when the captcha passes
     */
    private function validateCaptcha(PageContext $context): ?string
    {
        /** @var CaptchaService $captchaService */
        $captchaService = app(CaptchaService::class);

        if (!$captchaService->isEnabled('password_reset')) {
            return null;
        }

        $captchaResponse =
            request()->input('g-recaptcha-response') ?? request()->input('h-captcha-response') ?? request()->input(
                'cf-turnstile-response',
            ) ?? request()->input('smart-token');

        if (empty($captchaResponse)) {
            return __('auth.captcha_required');
        }

        if (!$captchaService->verify($captchaResponse, $captchaService->getType() . ':password_reset')) {
            return __('auth.captcha_invalid');
        }

        return null;
    }

    private function stringInput(PageContext $context, string $key): ?string
    {
        $value = $context->input($key);

        return is_string($value) ? $value : null;
    }
}
