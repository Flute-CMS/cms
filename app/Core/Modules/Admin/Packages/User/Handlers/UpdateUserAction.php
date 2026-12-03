<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Admin\Packages\User\Surfaces\UserEditSurface;
use Flute\Admin\Packages\User\Surfaces\UserFormBuilder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Mail\EmailTemplateCatalog;
use Flute\Core\Players\PlayerService;
use Throwable;

/**
 * Persists the player account form. Balance moves only through the ledger; per-record gate runs upstream.
 */
final class UpdateUserAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $data = $ctx->all();

        $errors = self::validate($user, $data);
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $previousName = (string) $user->name;
        $user->name = trim((string) $data['name']);
        $user->login = trim((string) $data['login']);

        $uri = trim((string) ( $data['uri'] ?? '' ));
        $user->uri = $uri !== '' ? $uri : null;

        $avatar = trim((string) ( $data['avatar'] ?? '' ));
        $user->avatar = $avatar !== '' ? $avatar : null;

        $banner = trim((string) ( $data['banner'] ?? '' ));
        $user->banner = $banner !== '' ? $banner : null;

        if (array_key_exists('locale', $data)) {
            $locale = (string) $data['locale'];
            $user->locale = in_array($locale, LocaleText::locales(), true) ? $locale : null;
        }

        $email = trim((string) ( $data['email'] ?? '' ));
        $emailPending = false;
        if ($email !== (string) $user->email) {
            // Sign-up and e-mail-change links share one table: a link still out for the old address would confirm the new one.
            auth()->revokeVerificationTokens($user);
        }
        if ($email === '') {
            $user->email = null;
        } elseif ($email !== $user->email) {
            if (config('auth.registration.confirm_email')) {
                $user->pendingEmail = $email;
                self::sendEmailChangeConfirmation($user, $email);
                $emailPending = true;
            } else {
                $user->email = $email;
            }
        }

        $user->verified = filter_var($data['verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $user->hidden = filter_var($data['hidden'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (user()->can('admin.boss')) {
            $user->approved = filter_var($data['approved'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $user->saveOrFail();
        app(PlayerService::class)->accountRenamed($user, $previousName);

        ( new UserAuditRecorder() )->updated($user);

        $result = ActionResult::make()
            ->toast(__('admin-users.messages.save_success'), 'success')
            ->closeSurface(UserEditSurface::ID)
            // Hosts that keep the form on screen (the player card) need the
            // dirty flag cleared, or the floating save-bar survives the save.
            ->markClean(UserFormBuilder::FORM_ID)
            ->reload('player-detail')
            ->withDedicatedAudit();

        if ($emailPending) {
            $result->toast(__('admin-users.messages.pending_email_queued'), 'warning');
        }

        return $result;
    }

    private static function sendEmailChangeConfirmation(User $user, string $email): void
    {
        try {
            template()->addNamespace('flute', path('app/Themes/standard/views'));
            $verificationToken = auth()->createVerificationToken($user, $email)->rawToken;
            email()->sendTemplate(
                $email,
                EmailTemplateCatalog::EMAIL_CONFIRMATION,
                [
                    'url' => url('confirm-email/' . $verificationToken),
                    'name' => $user->name,
                ],
                $user->locale,
            );
        } catch (Throwable $e) {
            logs()->warning('Failed to send email change confirmation from admin: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private static function validate(User $user, array $data): array
    {
        $errors = [];

        $name = trim((string) ( $data['name'] ?? '' ));
        $login = trim((string) ( $data['login'] ?? '' ));
        $email = trim((string) ( $data['email'] ?? '' ));
        $uri = trim((string) ( $data['uri'] ?? '' ));

        if ($name === '') {
            $errors['name'] = __('admin-users.edit.name_required');
        }

        if ($login === '') {
            $errors['login'] = __('admin-users.edit.login_required');
        } elseif (self::takenBy('login', $login, $user->id)) {
            $errors['login'] = __('admin-users.edit.login_taken');
        }

        if ($uri !== '' && $uri !== $user->uri && preg_match(User::URI_PATTERN, $uri) !== 1) {
            $errors['uri'] = __('validator.regex', [':attribute' => __('admin-users.fields.uri.label')]);
        } elseif ($uri !== '' && self::takenBy('uri', $uri, $user->id)) {
            $errors['uri'] = __('validator.unique');
        }

        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = __('admin-users.edit.email_invalid');
            } elseif (self::takenBy('email', $email, $user->id)) {
                $errors['email'] = __('admin-users.edit.email_taken');
            }
        }

        return $errors;
    }

    private static function takenBy(string $field, string $value, int $ownId): bool
    {
        // Soft-deleted accounts keep their row and its unique login/email.
        $found = User::withTrashed()->where($field, $value)->fetchOne();

        return $found instanceof User && $found->id !== $ownId;
    }
}
