<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

use Flute\Core\Cache\CacheManager;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Auth\Services\AuthService;
use Flute\Core\Modules\Payments\Services\StarterCurrency;
use Flute\Core\Resilience\Locks;
use RuntimeException;
use Throwable;

/**
 * The owner's account and the site's name, address and currency, from the «you and your site» answers.
 */
final class OwnerSetup
{
    private const PROOF = 'installer.owner_proof';

    /** Whether the last {@see isOwned()} could not reach the database. */
    private bool $unanswered = false;

    public function __construct(
        private readonly InstallerConfig $installer,
    ) {
    }

    /**
     * A sign-in name from the e-mail; a short local part borrows the domain: `me@arena.gg` → `me_arena`.
     */
    public static function loginFrom(string $email): string
    {
        $clean = static fn(string $part): string => trim((string) preg_replace('/[^a-zA-Z0-9._-]/', '', $part), '._-');
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $login = $clean($local);

        if (strlen($login) < 6) {
            $login = trim($login . '_' . $clean(explode('.', $domain)[0]), '_');
        }

        if (strlen($login) < 6) {
            $login = $login === '' ? 'site_owner' : $login . '_owner';
        }

        return substr($login, 0, 20);
    }

    /** What the admin greets the owner by until they set a name: `owner@x.io` → `Owner`. */
    public static function nameFrom(string $email, string $login): string
    {
        $local = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', strstr($email, '@', true) ?: ''));

        return mb_strlen($local) >= 3 ? mb_convert_case($local, MB_CASE_TITLE) : $login;
    }

    /**
     * @param array{email: string, login: string, password: string} $owner
     */
    public function owner(array $owner): User
    {
        $user = $this->existing();

        // A user row the wizard did not write means the database belongs to another site.
        if ($user === null && User::query()->count() > 0) {
            throw new RuntimeException(__('install.db.err.taken'));
        }

        if ($user === null) {
            $user = new User();
            $user->avatar = config('profile.default_avatar');
            $user->banner = config('profile.default_banner');
            $user->verified = true;

            $role = Role::findOne(['name' => 'admin']);

            if ($role !== null) {
                $user->addRole($role);
            }
        }

        $user->login = $owner['login'];
        $user->name = self::nameFrom($owner['email'], $owner['login']);
        $user->email = $owner['email'];
        $user->setPassword($owner['password']);
        $user->save();

        $this->installer->setParams([
            'admin_user_exists' => true,
            'admin_user_id' => (int) $user->id,
            'admin_email' => $owner['email'],
            'admin_login' => $owner['login'],
            'admin_password_hash' => (string) $user->password,
        ]);

        return $user;
    }

    /**
     * Whether the install already belongs to the owner this wizard made. An owner the configured database no longer
     * holds (the row deleted, the database emptied or swapped) leaves nothing to guard: the record is dropped and the
     * database and account stages open again. A recorded owner the database still holds keeps the lock even when the
     * flag was lost. A database that does not answer proves nothing and keeps the lock.
     */
    public function isOwned(): bool
    {
        $this->unanswered = false;
        $flagged = (bool) $this->installer->getParams('admin_user_exists', false);
        if (!$flagged && $this->recordedId() === 0) {
            return false;
        }

        try {
            $tables = db()->hasTable('users');
            $owner = $tables ? $this->existing() : null;
        } catch (Throwable $e) {
            logs('installer')->warning('Owner check failed, the install stays locked: ' . $e->getMessage());
            $this->unanswered = true;

            return true;
        }

        if ($owner !== null) {
            $hash = (string) $owner->password;
            if (
                !$flagged
                || $this->recordedId() !== (int) $owner->id
                || $this->installer->getParams('admin_password_hash', '') !== $hash
            ) {
                $this->installer->setParams([
                    'admin_user_exists' => true,
                    'admin_user_id' => (int) $owner->id,
                    'admin_login' => (string) $owner->login,
                    'admin_email' => (string) $owner->email,
                    'admin_password_hash' => $hash,
                ]);
            }

            return true;
        }

        $kept = $tables ? ['database', 'schema', 'tables'] : ['database'];
        $this->installer->setParams([
            'admin_user_exists' => false,
            'admin_user_id' => 0,
            'admin_login' => '',
            'admin_email' => '',
            'admin_password_hash' => '',
            'done' => array_values(array_intersect($this->installer->done(), $kept)),
        ]);

        return false;
    }

    /**
     * The owner this wizard made, while the install runs: by the id recorded when it was made, so a repeated account
     * stage that changed the login still finds it. Installs from before the id was recorded go by the login.
     */
    public function existing(): ?User
    {
        $id = $this->recordedId();
        if ($id > 0) {
            return User::findByPK($id);
        }

        $known = (string) $this->installer->getParams('admin_login', '');

        return $known !== '' ? User::findOne(['login' => $known]) : null;
    }

    private function recordedId(): int
    {
        return (int) $this->installer->getParams('admin_user_id', 0);
    }

    /**
     * Whether the visitor is signed in as the owner this wizard made, or proved the owner's password while the database
     * did not answer ({@see databaseRefusal()}). A database that does not answer signs nobody in.
     */
    public function isSignedIn(): bool
    {
        $hash = (string) $this->installer->getParams('admin_password_hash', '');
        if ($hash !== '' && hash_equals(hash('sha256', $hash), (string) session()->get(self::PROOF, ''))) {
            return true;
        }

        if ($this->unanswered) {
            return false;
        }

        try {
            $owner = $this->existing();
        } catch (Throwable) {
            return false;
        }

        return $owner !== null && user()->isLoggedIn() && user()->getCurrentUser()?->id === $owner->id;
    }

    /** Whether the last {@see isOwned()} kept the lock only because the database did not answer. */
    public function databaseLost(): bool
    {
        return $this->unanswered;
    }

    /**
     * The database stage of an install that has its owner; call after {@see isOwned()} returned true. A database that
     * answers holds the owner, and the stage stays shut. One that does not answer proves nothing, so the lock holds
     * against a visitor; the owner's password, checked against the hash kept with the installer state when the
     * account was made, reopens the stage and counts as the owner's sign-in for the rest of the install.
     *
     * @return null|array<string, mixed> the refusal, or null when the stage may run
     */
    public function databaseRefusal(#[\SensitiveParameter] string $password, string $ip): ?array
    {
        if (!$this->unanswered) {
            return ['ok' => false, 'message' => __('install.run.err.db_locked'), 'step' => 'db'];
        }

        $hash = (string) $this->installer->getParams('admin_password_hash', '');
        if ($hash === '') {
            return ['ok' => false, 'message' => __('install.run.err.db_lost_old'), 'step' => 'db'];
        }

        if ($this->isSignedIn()) {
            return null;
        }

        $refused = [
            'ok' => false,
            'message' => __('install.run.err.db_lost'),
            'field' => 'owner_password',
            'step' => 'db',
        ];
        if ($password === '') {
            return $refused;
        }

        if (!$this->spendPasswordTry($ip)) {
            return ['message' => __('def.too_many_requests')] + $refused;
        }

        if (!password_verify($password, $hash)) {
            return $refused;
        }

        session()->migrate(true);
        session()->set(self::PROOF, hash('sha256', $hash));

        return null;
    }

    /**
     * Spent before a password check: the answer tells whether the future admin's password is right. Per source first,
     * so one visitor cannot spend the site-wide ceiling that bounds a spread guess.
     */
    public function spendPasswordTry(string $ip): bool
    {
        if ($this->unanswered) {
            return self::cachedTries($ip);
        }

        try {
            throttler()->throttle(['action' => 'installer_owner_password', 'ip' => $ip], 5, 300, 2);
            throttler()->throttle(['action' => 'installer_owner_password'], 60, 300);
        } catch (TooManyRequestsException) {
            return false;
        } catch (Throwable) {
            return self::cachedTries($ip);
        }

        return true;
    }

    /**
     * The throttler's buckets live in the database; one that does not answer has the tries counted in the cache. One
     * lock covers both counters, so parallel tries cannot spend the same remainder; a count that is not stored refuses.
     */
    private static function cachedTries(string $ip): bool
    {
        $lock = Locks::acquire('installer.owner_password', 10);
        if ($lock === null) {
            return false;
        }

        try {
            $pool = app(CacheManager::class)->getAdapter()->getAdapter();
            foreach ([
                ['installer_owner_password_ip.' . hash('xxh128', $ip), 5],
                ['installer_owner_password_site', 60],
            ] as [
                $key,
                $limit,
            ]) {
                $item = $pool->getItem($key);
                $window = $item->get();
                $window = is_array($window) && ( $window[1] ?? 0 ) > time() ? $window : [0, time() + 300];
                if ($window[0] >= $limit) {
                    return false;
                }

                $item->set([$window[0] + 1, $window[1]]);
                $item->expiresAt(new \DateTimeImmutable('@' . $window[1]));
                if (!$pool->save($item)) {
                    return false;
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        } finally {
            $lock->release();
        }
    }

    /** Whether the password is the owner's: a sign-in that failed after the owner was made is resumed this way. */
    public function proves(#[\SensitiveParameter] string $password): bool
    {
        $hash = $this->existing()?->password;

        return is_string($hash) && $hash !== '' && password_verify($password, $hash);
    }

    /**
     * @param array{name: string, url: string, timezone: string} $site
     */
    public function site(array $site): void
    {
        $app = (array) config('app');
        $app['name'] = $site['name'];
        $app['url'] = rtrim($site['url'], '/');
        $app['timezone'] = $site['timezone'];
        config()->set('app', $app);

        // Money starts one-to-one: the local currency at rate 1, the balance named after it.
        [$currency, $balance] = StarterCurrency::forLocale((string) config('lang.locale', 'en'));
        $lk = (array) config('lk');
        $lk['currency_view'] = $balance;
        config()->set('lk', $lk);
        config()->save();

        try {
            StarterCurrency::seed($currency);
        } catch (Throwable $e) {
            logs('installer')->warning('Starter currency not created', ['message' => $e->getMessage()]);
        }
    }

    /** The owner leaves the wizard already signed in; a failure only costs them a login form. */
    public function signIn(User $user): bool
    {
        try {
            app(AuthService::class)->authenticateById((int) $user->id, true, passwordProven: true);
            // Until the install finishes no request restores a signed-in user, so the later stages go by this proof.
            session()->set(self::PROOF, hash('sha256', (string) $user->password));

            return true;
        } catch (Throwable $e) {
            logs('installer')->warning('Owner was not signed in after install: ' . $e->getMessage());

            return false;
        }
    }
}
