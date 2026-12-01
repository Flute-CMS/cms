<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\OwnerRecoveryRefusedException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Auth\Services\OwnerRecovery;
use Flute\Core\Modules\Auth\Services\OwnerRecoveryVerdict;
use Flute\Core\Wire\Contracts\SignInSurface;

/** `/recover-owner`: file check, choice of the owner account, new password. */
final class OwnerRecoverySurface implements SignInSurface
{
    public const ID = 'auth.owner-recovery';

    public const FRAGMENT = 'owner-recovery';

    public function __construct(
        private readonly OwnerRecovery $recovery,
    ) {
    }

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
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('check')->handler(fn(PageContext $ctx) => $this->check()))
            ->register(ActionDescriptor::make('renew')->handler(fn(PageContext $ctx) => $this->renew()))
            ->register(ActionDescriptor::make('choose')->handler(fn(PageContext $ctx) => $this->choose($ctx)))
            ->register(ActionDescriptor::make('reset')->handler(fn(PageContext $ctx) => $this->reset($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /**
     * What the page shows for this browser now; issues a code when it has none.
     *
     * @return array<string, mixed>
     */
    public function card(?string $problem = null): array
    {
        $account = $this->recovery->hasPassed() ? $this->recovery->chosen() : null;
        if ($account !== null) {
            return [
                'step' => 'password',
                'account' => self::label($account),
                'twoFactor' => $account->hasTwoFactorEnabled(),
                'leftover' => $this->recovery->fileLeft(),
            ];
        }

        if ($this->recovery->hasPassed()) {
            $owners = $this->recovery->owners();
            if ($owners !== []) {
                return [
                    'step' => 'choose',
                    'owners' => array_map(static fn(User $u): array => [
                        'id' => $u->id,
                        'label' => self::label($u),
                    ], $owners),
                    'leftover' => $this->recovery->fileLeft(),
                ];
            }

            return ['step' => 'none'];
        }

        if ($this->recovery->hasExpiredCode()) {
            return ['step' => 'expired', 'leftover' => $this->recovery->clearExpired()];
        }

        return [
            'step' => 'code',
            'code' => $this->recovery->code() ?? $this->recovery->issue(),
            'file' => OwnerRecovery::FILE,
            'minutes' => intdiv(OwnerRecovery::TTL, 60),
            'problem' => $problem,
        ];
    }

    private function check(): ActionResult
    {
        $this->guard();

        try {
            $verdict = $this->recovery->check();
        } catch (TooManyRequestsException) {
            return $this->show($this->card('throttled'));
        }

        return $this->show($this->card(match ($verdict) {
            OwnerRecoveryVerdict::Missing => 'missing',
            OwnerRecoveryVerdict::Mismatch => 'mismatch',
            OwnerRecoveryVerdict::Passed, OwnerRecoveryVerdict::Expired => null,
        }));
    }

    private function renew(): ActionResult
    {
        $this->guard();

        if (!$this->recovery->hasPassed()) {
            $this->recovery->clearExpired();
            $this->recovery->issue();
        }

        return $this->show($this->card());
    }

    private function choose(PageContext $context): ActionResult
    {
        $this->guard();

        $id = filter_var($context->input('user'), FILTER_VALIDATE_INT);

        if ($id === false || !$this->recovery->choose($id)) {
            return $this->show($this->card())->toast(__('owner-recovery.choose_refused'), 'error');
        }

        return $this->show($this->card());
    }

    private function reset(PageContext $context): ActionResult
    {
        $this->guard();

        $password = $context->input('password');
        $confirmation = $context->input('password_confirmation');
        $min = (int) config('auth.validation.password.min_length', 8);
        $max = (int) config('auth.validation.password.max_length', 64);

        if (!is_string($password) || mb_strlen($password) < $min || mb_strlen($password) > $max) {
            return ActionResult::make()
                ->validationErrors(['password' => [__('owner-recovery.password_length', [
                    'min' => $min,
                    'max' => $max,
                ])]])
                ->withDedicatedAudit();
        }

        if (!is_string($confirmation) || !hash_equals($password, $confirmation)) {
            return ActionResult::make()
                ->validationErrors(['password_confirmation' => [__('owner-recovery.password_mismatch')]])
                ->withDedicatedAudit();
        }

        try {
            $user = $this->recovery->reset($password, filter_var($context->input('no_2fa'), FILTER_VALIDATE_BOOL));
        } catch (OwnerRecoveryRefusedException) {
            return $this->show($this->card())->toast(__('owner-recovery.pass_gone'), 'error');
        }

        return $this->show([
            'step' => 'done',
            'account' => self::label($user),
            'leftover' => $this->recovery->fileLeft(),
            'file' => OwnerRecovery::FILE,
        ]);
    }

    private function guard(): void
    {
        if (!is_installed() || !OwnerRecovery::isEnabled()) {
            throw new ActionUnauthorizedException('owner-recovery');
        }
    }

    /** @param array<string, mixed> $card */
    private function show(array $card): ActionResult
    {
        return ActionResult::make()
            ->replace(
                '[data-wire-fragment="' . self::FRAGMENT . '"]',
                (string) view('flute::components.owner-recovery.card', $card),
            )
            ->withDedicatedAudit();
    }

    private static function label(User $user): string
    {
        $login = (string) $user->login;

        return $login !== '' && $login !== $user->name ? $user->name . ' · ' . $login : (string) $user->name;
    }
}
