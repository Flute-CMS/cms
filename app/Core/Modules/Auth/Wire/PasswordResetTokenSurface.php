<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Exceptions\PasswordResetTokenExpiredException;
use Flute\Core\Exceptions\PasswordResetTokenNotFoundException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Wire\Contracts\SignInSurface;
use Nette\Schema\ValidationException;
use Throwable;

/**
 * Password-reset completion surface (security-critical).
 * Token is a bearer secret in POST (never an identity claim); AuthService verifies.
 * CSRF/throttle via web on /wire.
 */
final class PasswordResetTokenSurface implements SignInSurface
{
    public const ID = 'auth.password-reset-token';

    public function id(): string
    {
        return self::ID;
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
        return null;
    }

    private function reset(PageContext $context): ActionResult
    {
        if (!PasswordResetSurface::featureEnabled()) {
            throw new ActionUnauthorizedException('reset');
        }

        $password = $this->stringInput($context, 'password');
        $passwordConfirmation = $this->stringInput($context, 'password_confirmation');
        $token = $this->stringInput($context, 'token');

        $validation = $this->validator($password, $passwordConfirmation);
        if ($validation !== null) {
            return ActionResult::make()->validationErrors($validation);
        }

        try {
            auth()->resetPasswordToken((string) $token, (string) $password);

            flash()->success(__('auth.reset.success_reset'));

            ( new AdminAuditRecorder() )->record('auth.password_reset_completed', 'auth', null);

            return ActionResult::make()
                ->event('flute:redirect', ['url' => url('/'), 'delay' => 1500])
                ->withDedicatedAudit();
        } catch (ValidationException $e) {
            $result = ActionResult::make();

            foreach ($e->getMessageObjects() as $error) {
                $result->toast(__($error->code, $error->variables), 'error');
            }

            return $result;
        } catch (UserNotFoundException $e) {
            return ActionResult::make()->toast(__('def.user_not_found'), 'error');
        } catch (PasswordResetTokenExpiredException $e) {
            flash()->error(__('auth.reset.token_expired'));

            return ActionResult::make()->event('flute:redirect', ['url' => url('/'), 'delay' => 1500]);
        } catch (PasswordResetTokenNotFoundException $e) {
            flash()->error(__('auth.reset.token_not_found'));

            return ActionResult::make()->event('flute:redirect', ['url' => url('/'), 'delay' => 1500]);
        } catch (TooManyRequestsException $e) {
            return ActionResult::make()->toast(__('auth.too_many_requests'), 'error');
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast(is_debug() ? $e->getMessage() : __('def.unknown_error'), 'error');
        }
    }

    /**
     * @return array<string, string[]>|null
     */
    private function validator(
        #[\SensitiveParameter]
        ?string $password,
        #[\SensitiveParameter]
        ?string $passwordConfirmation,
    ): ?array {
        $result = validator()->validate([
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'password' => [
                'required',
                'confirmed',
                'min-str-len:' . config('auth.validation.password.min_length'),
                'max-str-len:' . config('auth.validation.password.max_length'),
            ],
            'password_confirmation' => 'required',
        ]);

        if ($result) {
            return null;
        }

        return ['password' => [__('validator.invalid', ['attribute' => 'password'])]];
    }

    private function stringInput(PageContext $context, string $key): ?string
    {
        $value = $context->input($key);

        return is_string($value) ? $value : null;
    }
}
