<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\DuplicateEmailException;
use Flute\Core\Exceptions\DuplicateLoginException;
use Flute\Core\Exceptions\TemporaryUserException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Legal\Consents;
use Flute\Core\Modules\Auth\Events\RegisterValidatingEvent;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Services\CaptchaService;
use Flute\Core\Wire\Contracts\WireSurface;
use Nette\Schema\ValidationException;
use Throwable;

/**
 * Public registration wire surface (security-critical).
 * Guards: validator + RegisterValidatingEvent rule merge (module rules win);
 * captcha 'register'; success toast / close auth-modal / redirect '/' (1500ms).
 * CSRF/throttle via web on /wire.
 */
final class RegisterSurface implements WireSurface
{
    public const ID = 'auth.register';

    public function id(): string
    {
        return self::ID;
    }

    /**
     * Public, unauthenticated flow — anyone may register. Per-action permissions
     * (none here) are still re-checked by the ActionExecutor.
     */
    public function authorize(PageContext $context): bool
    {
        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('register')->handler(
            fn(PageContext $ctx) => $this->register($ctx),
        ));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        // No server-pushed fragments: success closes the modal and redirects.
        return null;
    }

    private function register(PageContext $context): ActionResult
    {
        // Same gate as the /register page (auth_enabled + RegisterMiddleware):
        // an owner who turned password sign-up off must not keep it on /wire.
        if (!config('app.auth_enabled', true) || config('auth.only_social', false)) {
            throw new ActionUnauthorizedException('register');
        }

        if (Honeypot::isTripped($context)) {
            return ActionResult::make()->validationErrors(['email' => [__('validator.invalid', [
                'attribute' => 'email',
            ])]]);
        }

        $name = $this->stringInput($context, 'name');
        $login = $this->stringInput($context, 'login');
        $email = $this->stringInput($context, 'email');
        $password = $this->stringInput($context, 'password');
        $passwordConfirmation = $this->stringInput($context, 'password_confirmation');

        $consents = app(Consents::class);
        $documents = $consents->required();
        $validation = $this->validator($name, $login, $email, $password, $passwordConfirmation) ?? [];
        if ($documents !== [] && !filter_var($context->input(Consents::FIELD), FILTER_VALIDATE_BOOLEAN)) {
            $validation[Consents::FIELD] = [__('legal.consent.required')];
        }
        if ($validation !== []) {
            return ActionResult::make()->validationErrors($validation);
        }

        $extensions = $this->validateExtensions($name, $login, $email, $password);
        if (!$extensions->isOk()) {
            return $extensions;
        }

        $captchaError = $this->validateCaptcha();
        if ($captchaError !== null) {
            return ActionResult::make()->toast($captchaError, 'error');
        }

        $rememberMe = filter_var($context->input('rememberMe'), FILTER_VALIDATE_BOOLEAN);

        $credentials = [
            'email' => $email,
            'login' => $login,
            'name' => $name,
            'password' => $password,
            'remember_me' => $rememberMe,
        ];

        try {
            if ($documents === []) {
                auth()->register($credentials, $rememberMe);
            } elseif (!$this->registerWithConsent($consents, $credentials, $documents, $rememberMe)) {
                return ActionResult::make()
                    ->toast(__('auth.register_success'), 'success')
                    ->event('flute:redirect', ['url' => (string) url(route('login')), 'delay' => 1500]);
            }
        } catch (ConsentRequiredException $e) {
            // The account exists but its consent did not reach the journal: no session, the login page asks again.
            app(LoginFlow::class)->armConsentChallenge($e->getUser()->id, $rememberMe);

            return ActionResult::make()
                ->toast(__('def.unknown_error'), 'error')
                ->event('flute:redirect', ['url' => (string) url(route('login')), 'delay' => 1500]);
        } catch (ValidationException $e) {
            $result = ActionResult::make();
            foreach ($e->getMessageObjects() as $error) {
                $result->toast(__($error->code, $error->variables), 'error');
            }

            return $result;
        } catch (TooManyRequestsException $e) {
            return ActionResult::make()->toast(__('auth.too_many_requests'), 'error');
        } catch (DuplicateLoginException $e) {
            return ActionResult::make()->validationErrors(['login' => [__('auth.duplicate_login')]]);
        } catch (DuplicateEmailException $e) {
            return ActionResult::make()->validationErrors(['email' => [__('auth.duplicate_email')]]);
        }

        $message = app('auth.registration.confirm_email') ? __('auth.register_email') : __('auth.register_success');

        $currentUser = user()->getCurrentUser();
        ( new AdminAuditRecorder() )->record('auth.registered', 'user', $currentUser?->id, [
            'login' => $login,
        ]);

        return ActionResult::make()
            ->toast($message, 'success')
            ->closeSurface('auth-modal')
            ->event('flute:redirect', ['soft' => true])
            ->withDedicatedAudit();
    }

    /**
     * Dispatches RegisterValidatingEvent to collect module rules, merged over the base rules (module rules win).
     * RegisterValidatingEvent to collect module rules, merge them over the base
     * rules (module rules win), then validate.
     *
     * @return array<string, string[]>|null validation errors keyed by field, or null when valid
     */
    private function validator(
        ?string $name,
        ?string $login,
        ?string $email,
        ?string $password,
        ?string $passwordConfirmation,
    ): ?array {
        $validationEvent = new RegisterValidatingEvent([
            'name' => $name,
            'login' => $login,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ]);

        events()->dispatch($validationEvent, RegisterValidatingEvent::NAME);

        $baseRules = [
            'name' => [
                'required',
                'human-name',
                'min-str-len:' . config('auth.validation.name.min_length'),
                'max-str-len:' . config('auth.validation.name.max_length'),
            ],
            'login' => [
                'required',
                'regex:/^[\p{L}\p{N}._-]+$/u',
                'min-str-len:' . config('auth.validation.login.min_length'),
                'max-str-len:' . config('auth.validation.login.max_length'),
            ],
            'email' => [
                'required',
                'email',
                'max-str-len:255',
            ],
            'password' => [
                'required',
                'confirmed',
                'min-str-len:' . config('auth.validation.password.min_length'),
                'max-str-len:' . config('auth.validation.password.max_length'),
            ],
        ];

        $rules = array_merge($baseRules, $validationEvent->rules);

        $validator = validator();
        $ok = $validator->validate(
            [
                'name' => $name,
                'login' => $login,
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
            ],
            $rules,
            // Each message sits under its own field, so it does not name the field again.
            [
                'password.confirmed' => __('auth.password_mismatch'),
                'login.regex' => __('auth.login_rule'),
                'min-str-len' => __('validator.too_short'),
                'email.email' => __('validator.type_email'),
            ],
        );

        if ($ok) {
            return null;
        }

        return $validator->getErrors()->toArray();
    }

    /**
     * Re-dispatch RegisterValidatingEvent; honour stop/_global toast / field errors.
     */
    private function validateExtensions(
        ?string $name,
        ?string $login,
        ?string $email,
        ?string $password,
    ): ActionResult {
        $validationEvent = new RegisterValidatingEvent([
            'name' => $name,
            'login' => $login,
            'email' => $email,
            'password' => $password,
        ]);

        events()->dispatch($validationEvent, RegisterValidatingEvent::NAME);

        if ($validationEvent->stopValidation) {
            $result = ActionResult::make();
            if (isset($validationEvent->errors['_global'])) {
                $result->toast($validationEvent->errors['_global'], 'error');
            }
            // Not-ok after _global toast without field errors.
            $result->validationErrors([]);

            return $result;
        }

        if ($validationEvent->hasErrors()) {
            $fieldErrors = [];
            $result = ActionResult::make();

            foreach ($validationEvent->errors as $field => $message) {
                if ($field === '_global') {
                    $result->toast($message, 'error');
                } else {
                    $fieldErrors[$field] = is_array($message) ? $message : [$message];
                }
            }

            $result->validationErrors($fieldErrors);

            return $result;
        }

        return ActionResult::make();
    }

    /**
     * @return string|null an error message to toast, or null when the captcha passes
     */
    private function validateCaptcha(): ?string
    {
        /** @var CaptchaService $captchaService */
        $captchaService = app(CaptchaService::class);

        if (!$captchaService->isEnabled('register')) {
            return null;
        }

        $captchaResponse =
            request()->input('g-recaptcha-response') ?? request()->input('h-captcha-response') ?? request()->input(
                'cf-turnstile-response',
            ) ?? request()->input('smart-token');

        if (empty($captchaResponse)) {
            return __('auth.captcha_required');
        }

        if (!$captchaService->verify($captchaResponse, $captchaService->getType() . ':register')) {
            return __('auth.captcha_invalid');
        }

        return null;
    }

    /**
     * Account without a session, then the journal, then the ordinary login — its consent
     * gate is what reads the journal and refuses when the write failed.
     *
     * @param array<string, mixed> $credentials
     * @param list<string> $documents
     * @throws ConsentRequiredException the journal has no record of the tick
     * @return bool false when the account exists but its first login has to be finished on the login page
     */
    private function registerWithConsent(
        Consents $consents,
        array $credentials,
        array $documents,
        bool $rememberMe,
    ): bool {
        auth()->logout();
        $user = app(AuthenticationService::class)->register($credentials, establishSession: false);

        try {
            $consents->record($user, $documents, 'register');
        } catch (Throwable $e) {
            logs()->error('Consent journal failed for user #' . $user->id . ': ' . $e->getMessage());
        }

        if (config('auth.registration.confirm_email')) {
            return true;
        }

        try {
            auth()->authenticateById($user->id, $rememberMe, passwordProven: true);
        } catch (TwoFactorRequiredException|TemporaryUserException|TooManyRequestsException) {
            return false;
        }

        return true;
    }

    private function stringInput(PageContext $context, string $key): ?string
    {
        $value = $context->input($key);

        return is_string($value) ? $value : null;
    }
}
