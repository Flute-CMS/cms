<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use DateTimeImmutable;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\TemporaryUserException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Legal\Consents;
use Flute\Core\Modules\Auth\Events\SocialProviderAddedEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Services\DiscordService;
use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Completes account creation after OAuth social login (security-critical).
 * Guards: throttle('social_supplement', 5, 60, 3) first; validator; encrypted
 * pending-profile session (900s TTL); login/email uniqueness; SocialNetwork +
 * temp-user cleanup; UserRegisteredEvent / SocialProviderAddedEvent; Discord
 * role link when provider is Discord. CSRF/throttle also via web on /wire.
 */
final class SocialSupplementSurface implements WireSurface
{
    public const ID = 'auth.social-supplement';

    public function id(): string
    {
        return self::ID;
    }

    /**
     * Public flow reachable only with a valid pending social-supplement session;
     * the per-action handler re-validates that session. Page-level access is
     * already gated by SocialSupplementMiddleware on the page route.
     */
    public function authorize(PageContext $context): bool
    {
        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('complete')->handler(
            fn(PageContext $ctx) => $this->complete($ctx),
        ));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function complete(PageContext $context): ActionResult
    {
        $login = $this->stringInput($context, 'login');
        $email = $this->stringInput($context, 'email');
        $password = $this->stringInput($context, 'password');
        $passwordConfirmation = $this->stringInput($context, 'password_confirmation');

        try {
            $this->throttle('social_supplement', 5, 60, 3);
        } catch (TooManyRequestsException $e) {
            return ActionResult::make()->toast(__('auth.too_many_requests'), 'error');
        }

        $consents = app(Consents::class);
        $documents = $consents->required();
        $validation = $this->validator($login, $email, $password, $passwordConfirmation) ?? [];
        if ($documents !== [] && !filter_var($context->input(Consents::FIELD), FILTER_VALIDATE_BOOLEAN)) {
            $validation[Consents::FIELD] = [__('legal.consent.required')];
        }
        if ($validation !== []) {
            return ActionResult::make()->validationErrors($validation);
        }

        $pending = $this->readPendingProfile();

        if (!$pending) {
            return ActionResult::make()
                ->toast(__('auth.supplement.session_expired'), 'error')
                ->event('flute:redirect', ['url' => url(route('login')), 'delay' => 1500]);
        }

        $existingLogin = User::query()->where(['login' => $login])->fetchOne();
        if ($existingLogin) {
            return ActionResult::make()->toast(__('auth.duplicate_login'), 'error');
        }

        if (!empty($email)) {
            $existingEmail = User::query()->where(['email' => $email])->fetchOne();
            if ($existingEmail) {
                return ActionResult::make()->toast(__('auth.duplicate_email'), 'error');
            }
        }

        $socialId = $pending['social_id'] ?? null;
        $social = $socialId ? SocialNetwork::findByPK($socialId) : null;

        if (!$social) {
            return ActionResult::make()->toast(__('auth.errors.social_not_found'), 'error');
        }

        social()->findAndDeleteTemporaryUser($social->key, (string) $pending['identifier']);

        $avatarPath = $pending['photoURL'] ?? config('profile.default_avatar');

        $user = new User();
        $user->name = mb_substr($pending['displayName'] ?? $login, 0, 255);
        $user->login = $login;
        $resolvedEmail = !empty($email) ? $email : null;

        if (!$resolvedEmail && !empty($pending['email'])) {
            $emailTaken = User::query()->where(['email' => $pending['email']])->fetchOne();
            if (!$emailTaken) {
                $resolvedEmail = $pending['email'];
            }
        }

        $user->email = $resolvedEmail;
        $user->uri = null;
        $user->avatar = $avatarPath;
        // Only a provider-supplied e-mail is vouched for; a typed one goes through
        // the normal confirmation mail (EmailService::handleRegistered).
        $user->verified =
            !config('auth.registration.confirm_email')
            || $resolvedEmail === null
            || $resolvedEmail === ( $pending['email'] ?? null );

        if (!empty($password)) {
            $user->setPassword($password);
        }

        $userSocialNetwork = new UserSocialNetwork();
        $userSocialNetwork->value = $pending['identifier'];
        $userSocialNetwork->url = $pending['profileURL'] ?? null;
        $userSocialNetwork->name = $pending['displayName'] ?? null;
        $userSocialNetwork->user = $user;
        $userSocialNetwork->socialNetwork = $social;
        $userSocialNetwork->linkedAt = new DateTimeImmutable();

        if ($social->key === 'Discord' && !empty($userSocialNetwork->value)) {
            $userSocialNetwork->url = 'https://discord.com/users/' . $userSocialNetwork->value;
        }

        if (!empty($pending['photoURL'])) {
            $userSocialNetwork->setAdditional(['photoUrl' => $pending['photoURL']]);
        }

        try {
            transaction([$user, $userSocialNetwork])->run();
        } catch (\Cycle\Database\Exception\StatementException\ConstrainException $e) {
            logs()->warning($e);

            return ActionResult::make()->toast(__('auth.duplicate_login'), 'error');
        }

        // Before any session: the login gate below reads this journal, and asks again if the write failed.
        try {
            $consents->record($user, $documents, 'social');
        } catch (\Throwable $e) {
            logs()->warning('Consent journal failed for user #' . $user->id . ': ' . $e->getMessage());
        }

        events()->dispatch(new UserRegisteredEvent($user), UserRegisteredEvent::NAME);
        events()->dispatch(new SocialProviderAddedEvent($social, $user), SocialProviderAddedEvent::NAME);

        if ($social->key === 'Discord') {
            app()->get(DiscordService::class)->linkRoles($user, $user->roles);
        }

        $this->clearPendingProfile();

        try {
            // The identity was attached while creating the account, before any session.
            app(\Flute\Core\Authorization\ElevationService::class)->rememberSocialSignIn($user->id, true);
            auth()->authenticateById($user->id, config('auth.remember_me'), true);
        } catch (TwoFactorRequiredException|TemporaryUserException|ConsentRequiredException $e) {
            // The account exists and the provider is linked; establishing the
            // session is what an id-based login may still refuse. Send them
            // through the login page instead of failing the registration.
            if ($e instanceof ConsentRequiredException) {
                app(LoginFlow::class)->armConsentChallenge($user->id, (bool) config('auth.remember_me'), true);
            }

            return ActionResult::make()
                ->toast(__('auth.register_success'), 'success')
                ->event('flute:redirect', ['url' => url(route('login')), 'delay' => 1500]);
        }

        return ActionResult::make()
            ->toast(__('auth.register_success'), 'success')
            ->event('flute:redirect', ['url' => url('/'), 'delay' => 1500]);
    }

    /**
     * View-data for the native partial: suggested login/email from pending social
     * profile, or empty fields if session is missing (page route already redirects).
     *
     * @return array<string, mixed>
     */
    public function viewData(PageContext $context): array
    {
        $pending = $this->readPendingProfile();

        if (!$pending) {
            return [
                'login' => '',
                'email' => '',
                'password' => '',
                'password_confirmation' => '',
                'emailFromSocial' => false,
            ];
        }

        $emailFromSocial = !empty($pending['email']);

        $login = !empty($pending['displayName']) ? $this->sanitizeLogin($pending['displayName']) : '';

        return [
            'login' => $login,
            'email' => $emailFromSocial ? $pending['email'] : '',
            'password' => '',
            'password_confirmation' => '',
            'emailFromSocial' => $emailFromSocial,
        ];
    }

    /**
     * Pending social profile from the encrypted session, with the 900s TTL check.
     *
     * @return array<string, mixed>|null
     */
    private function readPendingProfile(): ?array
    {
        $encrypted = session()->get('social_supplement');

        if (!$encrypted) {
            return null;
        }

        try {
            $data = json_decode(encrypt()->decrypt($encrypted), true);
        } catch (\Throwable $e) {
            return null;
        }

        if (empty($data['issued_at']) || ( time() - $data['issued_at'] ) > 900) {
            $this->clearPendingProfile();

            return null;
        }

        return $data;
    }

    private function clearPendingProfile(): void
    {
        session()->remove('social_supplement');
    }

    /**
     * Login regex, optional email and optional confirmed password.
     *
     * @return array<string, string[]>|null validation errors keyed by field, or null when valid
     */
    private function validator(
        ?string $login,
        ?string $email,
        ?string $password,
        ?string $passwordConfirmation,
    ): ?array {
        $rules = [
            'login' => [
                'required',
                'regex:/^[\p{L}\p{N}._-]+$/u',
                'min-str-len:' . config('auth.validation.login.min_length'),
                'max-str-len:' . config('auth.validation.login.max_length'),
            ],
            'email' => [
                'email',
                'max-str-len:255',
            ],
        ];

        $data = [
            'login' => $login,
            'email' => $email,
        ];

        if (!empty($password)) {
            $rules['password'] = [
                'confirmed',
                'min-str-len:' . config('auth.validation.password.min_length'),
                'max-str-len:' . config('auth.validation.password.max_length'),
            ];
            $data['password'] = $password;
            $data['password_confirmation'] = $passwordConfirmation;
        }

        $validator = validator();
        if ($validator->validate($data, $rules, ['login.regex' => __('auth.login_rule')])) {
            return null;
        }

        return $validator->getErrors()->toArray();
    }

    /**
     * Strips emojis and disallowed symbols, clamps to the max length, and returns '' when shorter than the minimum.
     */
    private function sanitizeLogin(string $displayName): string
    {
        $clean = preg_replace('/[^\p{L}\p{N}._-]/u', '', $displayName);

        $minLen = (int) config('auth.validation.login.min_length', 4);
        $maxLen = (int) config('auth.validation.login.max_length', 20);

        $clean = mb_substr($clean, 0, $maxLen);

        if (mb_strlen($clean) < $minLen) {
            return '';
        }

        return $clean;
    }

    /**
     * @throws TooManyRequestsException
     */
    private function throttle(string $key, int $maxRequest = 5, int $perMinute = 60, int $burstiness = 5): void
    {
        throttler()->throttle(['action' => $key, request()->ip()], $maxRequest, $perMinute, $burstiness);
    }

    private function stringInput(PageContext $context, string $key): ?string
    {
        $value = $context->input($key);

        return is_string($value) ? $value : null;
    }
}
