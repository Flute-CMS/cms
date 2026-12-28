<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\UserService;

use DateTimeImmutable;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Legal\Consents;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Throwable;

trait HandlesAuthSession
{
    public function initializeBySession(): void
    {
        if (!is_installed()) {
            return;
        }

        $userId = session()->get('user_id');

        if ($userId) {
            if (!is_int($userId) || $userId <= 0) {
                $this->sessionExpired();

                return;
            }

            $this->currentUser = $this->get($userId, false, ['roles', 'roles.permissions', 'blocksReceived']);

            if (!$this->currentUser) {
                $this->sessionExpired();

                return;
            }

            // The owner (or an admin) ended this device's session from elsewhere.
            if (!app(SessionDeviceService::class)->isBoundDeviceAlive($this->currentUser)) {
                logs()->info('auth.session.device_revoked', ['user_id' => $userId]);
                $this->sessionExpired();

                return;
            }

            if (!$this->checkPasswordFingerprint()) {
                $this->sessionExpired();
            }
        }
    }

    /**
     * A password reset/change must kill live cookie sessions too. Compares
     * the fingerprint stamped at login against the user's current password;
     * a session created before this check shipped has no fingerprint yet —
     * it gets one lazily instead of being logged out.
     */
    protected function checkPasswordFingerprint(): bool
    {
        $stored = session()->get('pwd_fp');
        $current = AuthenticationService::passwordFingerprint((string) $this->currentUser->password);

        if ($stored === null) {
            session()->set('pwd_fp', $current);

            return true;
        }

        return hash_equals($current, (string) $stored);
    }

    public function authSession(bool $force = false): void
    {
        if ($this->triedToLogin && !$force) {
            return;
        }

        if (!is_installed()) {
            return;
        }

        $request = request();
        if (!$request->hasAuthenticationCookie() && empty($this->userToken)) {
            $this->triedToLogin = true;

            return;
        }

        if ($request->hasSessionCookie() && session()->has('user_id')) {
            $this->initializeBySession();
        } elseif ($this->userToken) {
            $this->initializeByToken();
        }

        if ($this->currentUser) {
            $this->updateLastLogged();
        }

        $this->triedToLogin = true;
    }

    public function updateLastLogged(): void
    {
        if (!$this->currentUser || $this->currentUser->isOnline()) {
            return;
        }

        try {
            $this->currentUser->last_logged = new DateTimeImmutable();
            transaction($this->currentUser)->run();
        } catch (Throwable $e) {
            logs()->error($e);
        }
    }

    protected function initializeByToken(): void
    {
        $t0 = microtime(true);
        if (!$this->userToken || !is_installed()) {
            return;
        }

        if (!config('auth.remember_me')) {
            RememberToken::findOne(['token' => hash('sha256', $this->userToken)])?->delete();
            cookie()->remove('remember_token');
            $this->sessionExpired();

            return;
        }

        try {
            $tokenInfo = $this->authService->getInfoFromToken($this->userToken);

            if (empty($tokenInfo->user)) {
                logs()->warning('auth.token.no_user_for_token');
                $this->sessionExpired();

                return;
            }

            $securityTokenEnabled = (bool) config('auth.security_token');

            if ($securityTokenEnabled) {
                // The same cut of the header the device row was saved with.
                $currentDeviceDetails = mb_substr((string) request()->headers->get('User-Agent', ''), 0, 255);

                if (!SessionDeviceService::sameBrowser($currentDeviceDetails, $tokenInfo->userDevice->deviceDetails)) {
                    logs()->warning('auth.token.device_mismatch');
                    $this->sessionExpired();

                    return;
                }
            }

            if (config('auth.check_ip')) {
                $clientIp = request()->getClientIp();
                if ($tokenInfo->userDevice->ip !== $clientIp) {
                    logs()->warning('auth.token.ip_mismatch', [
                        'expected' => $tokenInfo->userDevice->ip,
                        'actual' => $clientIp,
                    ]);
                    $this->sessionExpired();

                    return;
                }
            }

            $this->currentUser = $this->get(
                (int) $tokenInfo->user->id,
                false,
                ['roles', 'roles.permissions', 'blocksReceived'],
            );

            if (!$this->currentUser) {
                $this->sessionExpired();

                return;
            }

            if (
                $this->currentUser->hasTwoFactorEnabled()
                && (bool) config('auth.two_factor.enabled', false)
                && !$tokenInfo->mfa_passed
            ) {
                logs()->warning('auth.token.mfa_required', ['user_id' => (int) $tokenInfo->user->id]);
                $this->sessionExpired();

                return;
            }

            // One read, and only on a site that asks for consent. Sessions already open are not re-checked.
            if (config('legal.consent.required', false) && app(Consents::class)->missing($this->currentUser) !== []) {
                logs()->info('auth.token.consent_required', ['user_id' => (int) $tokenInfo->user->id]);
                $this->sessionExpired();

                return;
            }

            // Same fixation defence as AuthenticationService::setCurrentUser().
            session()->migrate(true);
            session()->remove('auth_token');
            // A remembered device proves no credential.
            app(ElevationService::class)->clear();
            session()->set('user_id', $tokenInfo->user->id);
            session()->set(SessionDeviceService::SESSION_KEY, $tokenInfo->userDevice->id);
            session()->set('pwd_fp', AuthenticationService::passwordFingerprint((string) $this->currentUser->password));

            $dt = (int) round(( microtime(true) - $t0 ) * 1000);
            if ($dt >= 20) {
                logs()->info('auth.token.initialize_success', ['ms' => $dt, 'user_id' => (int) $tokenInfo->user->id]);
            } else {
                logs()->debug('auth.token.initialize_success', ['ms' => $dt, 'user_id' => (int) $tokenInfo->user->id]);
            }
        } catch (Throwable $e) {
            logs()->warning('auth.token.initialize_failed', ['reason' => $e->getMessage()]);
            $this->sessionExpired();
        }
    }

    protected function sessionExpired(): void
    {
        // Wipe the session data but keep the id: invalidate() re-issues the cookie, which clobbers a fresh login racing this request.
        // A guest session from a rejected remember_token holds only the login page's CSRF token: clearing it 403s that login.
        if (session()->has('user_id')) {
            session()->clear();
        }

        $this->currentUser = null;
        $this->permissionsCache = null;
        $this->rolesCache = null;
        $this->highestPriority = null;
        $this->triedToLogin = true;
    }
}
