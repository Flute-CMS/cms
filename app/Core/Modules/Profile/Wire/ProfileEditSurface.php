<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\GameLink\ProfileLinkBlock;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Modules\Auth\Events\SocialProviderRemovedEvent;
use Flute\Core\Modules\Profile\Support\ProfileEditData;
use Flute\Core\Players\PlayerService;
use Flute\Core\Privacy\PrivacyService;
use Flute\Core\Services\DiscordService;
use Flute\Core\Wire\Contracts\WireSurface;
use Throwable;

/**
 * Public profile-edit wire surface (HIGH risk: password/email change + delete).
 * Identity from session only. CSRF/throttle via web on /wire. authorize() requires auth.
 * Delete uses typed-login confirmation + two-step confirm handshake.
 */
final class ProfileEditSurface implements WireSurface
{
    use HandlesAccountCredentials;
    use HandlesGameLink;
    use HandlesNotificationSettings;
    use ResolvesProfileInput;

    public const ID = 'profile.edit';

    public function id(): string
    {
        return self::ID;
    }

    /**
     * Whole-surface gate: a logged-in user only. Per-action permissions are re-checked by the executor.
     */
    public function authorize(PageContext $context): bool
    {
        return user()->isLoggedIn();
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('saveProfile')->handler($this->saveProfile(...)))
            ->register(ActionDescriptor::make('saveAccount')->handler($this->saveAccount(...)))
            ->register(ActionDescriptor::make('cancelPendingEmail')->handler($this->cancelPendingEmail(...)))
            ->register(ActionDescriptor::make('savePassword')->handler($this->savePassword(...)))
            ->register(ActionDescriptor::make('savePrivacy')->handler($this->savePrivacy(...)))
            ->register(ActionDescriptor::make('changeVisibility')->handler($this->changeVisibility(...)))
            ->register(ActionDescriptor::make('removeSocial')->handler($this->removeSocial(...)))
            ->register(ActionDescriptor::make(ProfileLinkBlock::ACTION)->handler($this->gameLinkCode(...)))
            ->register(ActionDescriptor::make(ProfileLinkBlock::CONFIRM)->handler($this->gameLinkConfirm(...)))
            ->register(ActionDescriptor::make(ProfileLinkBlock::REJECT)->handler($this->gameLinkReject(...)))
            ->register(ActionDescriptor::make(ProfileLinkBlock::UNLINK)->handler($this->gameLinkUnlink(...)))
            ->register(ActionDescriptor::make('saveChannels')->handler($this->saveChannels(...)))
            ->register(ActionDescriptor::make('saveTemplates')->handler($this->saveTemplates(...)))
            ->register(ActionDescriptor::make('requestDataExport')->handler($this->requestDataExport(...)))
            ->register(ActionDescriptor::make('deleteAccount')->handler($this->deleteAccount(...)));
    }

    /**
     * Social list reloads after bind/unlink/visibility so cards stay current.
     */
    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId === ProfileLinkBlock::FRAGMENT) {
            return ProfileLinkBlock::render(user()->getCurrentUser());
        }

        if ($fragmentId === 'profile-pending-email') {
            return (string) view('flute::partials.profile-tabs.edit.pending-email', [
                'user' => user()->getCurrentUser(),
            ]);
        }

        if ($fragmentId !== 'profile-socials') {
            return null;
        }

        return (string) view('flute::partials.profile-tabs.edit.social', [
            'user' => user()->getCurrentUser(),
            'socials' => ProfileEditData::socials(user()->getCurrentUser()),
        ]);
    }

    /**
     * Profile tab: name + optional URI + privacy in one save (single form footer).
     */
    public function saveProfile(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        $rules = [
            'name' => [
                'required',
                'regex:/^(?!.*[<>])[\p{L}\p{N}\p{M}\p{Pd}\p{Pc}\p{Sk}\p{So}\s.\-_!"@#$%&*+,.:;?\\/\|()\[\]]+$/u',
                'min-str-len:' . config('auth.validation.name.min_length'),
                'max-str-len:' . config('auth.validation.name.max_length'),
            ],
        ];
        // Settings → Security "allow profile URI change" off: the slug stays as it is.
        $canChangeUri = (bool) config('profile.change_uri', true);
        // Empty URI clears the public slug; only validate format/unique when non-empty.
        $uriRaw = $canChangeUri ? $context->input('uri') : null;
        $uriTrimmed = is_string($uriRaw) ? trim($uriRaw) : '';
        if ($uriTrimmed !== '') {
            $rules['uri'] = [
                'nullable',
                'string',
                'max-str-len:60',
                'regex:' . User::URI_PATTERN,
                'unique:users,uri,' . $user->id,
            ];
        }
        // Privacy is optional for backward callers that only send name/uri.
        if ($context->input('privacy') !== null && $context->input('privacy') !== '') {
            $rules['privacy'] = 'required|in:hidden,visible';
        }

        $errors = $this->validateInput($context, $rules, ['min-str-len' => __('validator.too_short')]);
        if ($errors !== null) {
            return $errors;
        }

        try {
            $user->name = (string) $context->input('name');
            if ($canChangeUri) {
                $uri = $context->input('uri');
                $user->uri = $uri === null || $uri === '' ? null : (string) $uri;
            }

            $privacy = $context->input('privacy');
            $privacyChanged = false;
            if ($privacy === 'hidden' || $privacy === 'visible') {
                $nextHidden = $privacy === 'hidden';
                $privacyChanged = $user->hidden !== $nextHidden;
                $user->hidden = $nextHidden;
            }

            user()->updateUser($user);
            app(PlayerService::class)->accountRenamed($user);

            $audit = new UserAuditRecorder();
            $audit->profileUpdated($user);
            if ($privacyChanged) {
                $audit->privacyUpdated($user);
            }

            return ActionResult::make()
                ->toast(__('profile.edit.main.basic_information.save_changes_success'))
                ->withDedicatedAudit();
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->validationErrors(['name' => __('def.unknown_error')]);
        }
    }

    /**
     * Privacy-only save kept for older clients; same mapping as saveProfile.
     */
    public function savePrivacy(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        $errors = $this->validateInput($context, [
            'privacy' => 'required|in:hidden,visible',
        ]);
        if ($errors !== null) {
            return $errors;
        }

        $user->hidden = $context->input('privacy') === 'hidden';
        user()->updateUser($user);

        ( new UserAuditRecorder() )->privacyUpdated($user);

        return ActionResult::make()
            ->toast(__('profile.edit.main.profile_privacy.save_changes_success'))
            ->withDedicatedAudit();
    }

    public function changeVisibility(PageContext $context): ActionResult
    {
        $errors = $this->validateInput($context, ['socialKey' => 'required']);
        if ($errors !== null) {
            return $errors;
        }

        $user = user()->getCurrentUser();
        $socialNetwork = $user->getSocialNetwork((string) $context->input('socialKey'));

        if ($socialNetwork) {
            $socialNetwork->hidden = !$socialNetwork->hidden;
            transaction($socialNetwork)->run();
            ( new UserAuditRecorder() )->socialVisibilityToggled($user, (string) $context->input('socialKey'));
            // Whoever shows this link elsewhere (a server roster, a player card) drops what it kept.
            events()->dispatch(new UserChangedEvent($user), UserChangedEvent::NAME);
        }

        return ActionResult::make()->reload('profile-socials')->withDedicatedAudit();
    }

    /**
     * An account without a password keeps a social login, and a way to confirm itself: a second factor
     * or an identity it registered with. Links added later never confirm, so counting links is not enough.
     */
    public function removeSocial(PageContext $context): ActionResult
    {
        $errors = $this->validateInput($context, ['socialKey' => 'required|string']);
        if ($errors !== null) {
            return $errors;
        }

        $user = user()->getCurrentUser();
        $socialNetwork = $user->getSocialNetwork((string) $context->input('socialKey'));
        if (!$socialNetwork) {
            return ActionResult::make();
        }

        if (empty($user->password) && !$this->leavesAConfirmation($user, $socialNetwork)) {
            return ActionResult::make()->toast(__('profile.edit.social.last_social_network'), 'error');
        }

        // Same cooldown the bind flow enforces, so unlink → relink cannot dodge it.
        $cooldown = $socialNetwork->socialNetwork->cooldownTime;
        if (
            $cooldown > 0
            && $socialNetwork->linkedAt
            && ( time() - $socialNetwork->linkedAt->getTimestamp() ) < $cooldown
        ) {
            return ActionResult::make()->toast(__('profile.errors.social_delay'), 'error');
        }

        $key = (string) $context->input('socialKey');
        $externalId = (string) $socialNetwork->value;
        transaction($socialNetwork, 'delete')->run();
        $user->removeSocialNetwork($key);
        events()->dispatch(new SocialProviderRemovedEvent($user, $key, $externalId), SocialProviderRemovedEvent::NAME);

        if ($key === 'Discord') {
            try {
                app(DiscordService::class)->clearRoles($user);
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        ( new UserAuditRecorder() )->socialRemoved($user, (string) $context->input('socialKey'));

        return ActionResult::make()
            ->toast(__('profile.social_deleted'))
            ->reload('profile-socials')
            ->withDedicatedAudit();
    }

    private function leavesAConfirmation(User $user, UserSocialNetwork $removed): bool
    {
        $others = array_filter(
            $user->socialNetworks,
            static fn(UserSocialNetwork $link): bool => $link->id !== $removed->id,
        );

        if ($others === []) {
            return false;
        }

        if ($user->hasTwoFactorEnabled() || $removed->linkedSignedIn()) {
            return true;
        }

        foreach ($others as $link) {
            if (!$link->linkedSignedIn()) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Download my data": queues the GDPR export; the job notifies with a link.
     */
    public function requestDataExport(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        if (app(PrivacyService::class)->requestSelfExport($user) === null) {
            return ActionResult::make()->toast(__('profile.edit.privacy.export_limited'), 'warning');
        }

        return ActionResult::make()->toast(__('profile.edit.privacy.export_queued'))->withDedicatedAudit();
    }

    /**
     * Delete account: 1st call (no confirmed_action) → flute:confirm; 2nd → erase.
     * Typed login confirmation plus the current password, or a fresh sign-in for an account without one.
     * The erasure itself is {@see PrivacyService::requestErase()}: PII removed,
     * financial ledger kept anonymised.
     */
    public function deleteAccount(PageContext $context): ActionResult
    {
        $user = user()->getCurrentUser();

        // An account made through a social network may have no login: it confirms with its display name.
        $byLogin = !empty($user->login);
        $expected = $byLogin ? (string) $user->login : trim((string) $user->name);

        $rules = ['delete_confirmation' => 'required|string'];
        if (!empty($user->password)) {
            $rules['current_password'] = 'required|string';
        }

        $errors = $this->validateInput($context, $rules);
        if ($errors !== null) {
            return $errors;
        }

        if ($expected === '' || trim((string) $context->input('delete_confirmation')) !== $expected) {
            return ActionResult::make()->validationErrors([
                'delete_confirmation' => __(
                    'profile.edit.main.delete_account.'
                    . ( $byLogin ? 'confirmation_error' : 'confirmation_error_name' ),
                ),
            ]);
        }

        if (!empty($user->password)) {
            $refused = $this->refuseCurrentPassword($context, (int) $user->id, (string) $user->password);
            if ($refused !== null) {
                return $refused;
            }
        } elseif (!app(ElevationService::class)->passes()) {
            return ActionResult::make()->validationErrors([
                'delete_confirmation' => __('profile.edit.main.delete_account.reauth_required'),
            ]);
        }

        if (!$this->isConfirmed($context, 'delete_account_confirmation')) {
            return ActionResult::make()->event('flute:confirm', [
                'actionKey' => 'delete_account_confirmation',
                'message' => __('profile.edit.main.delete_account.confirm_message'),
                'type' => 'error',
                'confirmText' => __('def.delete'),
                'cancelText' => __('def.cancel'),
                'action' => 'deleteAccount',
                'surface' => self::ID,
            ]);
        }

        try {
            if (!app(PrivacyService::class)->requestErase($user)) {
                return ActionResult::make()->validationErrors([
                    'delete_confirmation' => __('profile.edit.main.delete_account.protected'),
                ]);
            }

            ( new UserAuditRecorder() )->selfDeleted($user);
            auth()->revokeSignIns($user);
            auth()->logout();

            return ActionResult::make()
                ->toast(__('profile.edit.main.delete_account.delete_success'))
                ->redirect(url('/')->__toString())
                ->withDedicatedAudit();
        } catch (Throwable $e) {
            return ActionResult::make()->validationErrors([
                'delete_confirmation' => __('profile.edit.main.delete_account.delete_failed'),
            ]);
        }
    }
}
