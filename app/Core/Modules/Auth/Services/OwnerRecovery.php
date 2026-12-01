<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Repositories\UserRepository;
use Flute\Core\Exceptions\OwnerRecoveryRefusedException;
use Flute\Core\Exceptions\TooManyRequestsException;
use Throwable;

/**
 * Gives the site owner a new password once they prove they can write the site's files: the page shows a code,
 * the owner puts it into {@see self::FILE} at the site root. Same trust as `php flute user:password`.
 */
final class OwnerRecovery
{
    public const FILE = 'flute-recovery.txt';

    public const TTL = 900;

    public const ATTEMPTS = 10;

    private const MAX_BYTES = 256;

    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private const CHALLENGE = 'owner_recovery';

    private const PASS = 'owner_recovery_pass';

    public function __construct(
        private readonly AdminUsersService $users,
    ) {
    }

    public static function isEnabled(): bool
    {
        return filter_var(config('auth.owner_recovery', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function path(): string
    {
        return rtrim(BASE_PATH, '/\\') . DIRECTORY_SEPARATOR . self::FILE;
    }

    /** The code this browser shows; null when it has none or it expired. */
    public function code(): ?string
    {
        $challenge = $this->challenge();

        return $challenge !== null && !$this->isOld($challenge['at']) && self::isBound($challenge)
            ? $challenge['code']
            : null;
    }

    public function hasExpiredCode(): bool
    {
        $challenge = $this->challenge();

        return $challenge !== null && $this->isOld($challenge['at']);
    }

    public function issue(): string
    {
        $bytes = random_bytes(16);
        $code = '';
        for ($i = 0; $i < 16; $i++) {
            $code .= ( $i > 0 && ( $i % 4 ) === 0 ? '-' : '' ) . self::ALPHABET[ord($bytes[$i]) & 31];
        }

        // A session id planted in the owner's browser would show the planter the same code; the cookie set
        // alongside it is what the planter does not have.
        $bind = bin2hex(random_bytes(16));
        cookie()->set(self::bindCookie(), $bind, self::TTL);
        session()->set(self::CHALLENGE, ['code' => $code, 'at' => time(), 'bind' => hash('sha256', $bind)]);

        return $code;
    }

    /**
     * @throws TooManyRequestsException past {@see self::ATTEMPTS} tries from one address in {@see self::TTL} seconds
     */
    public function check(): OwnerRecoveryVerdict
    {
        $this->throttle();

        $challenge = $this->challenge();
        if ($challenge === null) {
            return OwnerRecoveryVerdict::Expired;
        }

        if ($this->isOld($challenge['at'])) {
            $this->clearExpired();

            return OwnerRecoveryVerdict::Expired;
        }

        if (!self::isBound($challenge)) {
            return OwnerRecoveryVerdict::Expired;
        }

        $proof = $this->readProof();

        if ($proof === null) {
            return OwnerRecoveryVerdict::Missing;
        }

        if (!hash_equals($challenge['code'], $proof)) {
            return OwnerRecoveryVerdict::Mismatch;
        }

        session()->remove(self::CHALLENGE);
        cookie()->remove(self::bindCookie());
        session()->migrate(true);

        $owners = $this->owners();
        session()->set(self::PASS, [
            'id' => hash('sha256', 'owner-recovery|' . $challenge['code']),
            'at' => time(),
            'user' => count($owners) === 1 ? $owners[0]->id : null,
        ]);

        $this->removeFile();

        return OwnerRecoveryVerdict::Passed;
    }

    /** Deletes the file holding this browser's expired code; true when it could not be deleted. */
    public function clearExpired(): bool
    {
        $challenge = $this->challenge();
        if ($challenge === null || !$this->isOld($challenge['at'])) {
            return false;
        }

        $proof = $this->readProof();
        if ($proof === null || !hash_equals($challenge['code'], $proof)) {
            return false;
        }

        $this->removeFile();

        return $this->fileLeft();
    }

    public function hasPassed(): bool
    {
        return $this->pass() !== null;
    }

    public function chosen(): ?User
    {
        $id = $this->pass()['user'] ?? null;
        $user = is_int($id) ? $this->owner($id) : null;

        // Bound to an account that is no owner any more: the check is void, the page starts over.
        if (is_int($id) && $user === null) {
            session()->remove(self::PASS);
        }

        return $user;
    }

    /** An account is bound to the check once: a second choice, or an id that is not an owner, is refused. */
    public function choose(int $userId): bool
    {
        $pass = $this->pass();
        if ($pass === null || $pass['user'] !== null || $this->owner($userId) === null) {
            return false;
        }

        $pass['user'] = $userId;
        session()->set(self::PASS, $pass);

        return true;
    }

    /**
     * @throws OwnerRecoveryRefusedException when the check is gone, expired, already spent or its account is no owner
     */
    public function reset(#[\SensitiveParameter] string $password, bool $withoutTwoFactor): User
    {
        $pass = $this->pass();
        $user = is_int($pass['user'] ?? null) ? $this->owner($pass['user']) : null;

        if ($pass === null || $user === null) {
            session()->remove(self::PASS);

            throw new OwnerRecoveryRefusedException();
        }

        // Sessions are last-writer-wins, so the one use is counted in a locked row, not in the session.
        try {
            throttler()->throttle(
                ['action' => 'owner_recovery.spent', 'subject' => $pass['id']],
                1,
                86400,
                1,
                force: true,
            );
        } catch (TooManyRequestsException) {
            session()->remove(self::PASS);

            throw new OwnerRecoveryRefusedException();
        }

        session()->remove(self::PASS);

        $this->users->resetPassword($user, $password);

        $twoFactorOff = $withoutTwoFactor && $user->hasTwoFactorEnabled();
        if ($twoFactorOff) {
            $this->users->resetTwoFactor($user);
        }

        ( new AdminAuditRecorder() )->record('auth.owner_recovered', 'user', $user->id, [
            'two_factor_off' => $twoFactorOff,
        ]);

        $this->tellOwners($user);
        $this->removeFile();

        return $user;
    }

    /** @return list<User> accounts holding `admin.boss`, temporary ones never */
    public function owners(): array
    {
        $ids = array_map('intval', array_column(
            db()
                ->select('ur.user_id')
                ->distinct()
                ->from('user_roles AS ur')
                ->innerJoin('role_permissions', 'rp')
                ->on('rp.role_id', 'ur.role_id')
                ->innerJoin('permissions', 'p')
                ->on('p.id', 'rp.permission_id')
                ->where('p.name', 'admin.boss')
                ->fetchAll(),
            'user_id',
        ));

        if ($ids === []) {
            return [];
        }

        /** @var UserRepository $repository */
        $repository = rep(User::class);
        $found = $repository->select()->where('id', 'IN', new Parameter($ids))->orderBy('id')->fetchAll();

        return array_values(array_filter(
            $found,
            static fn(mixed $user): bool => $user instanceof User && self::isOwner($user),
        ));
    }

    public function fileLeft(): bool
    {
        clearstatcache(true, self::path());

        return @lstat(self::path()) !== false;
    }

    private function owner(int $userId): ?User
    {
        /** @var UserRepository $repository */
        $repository = rep(User::class);
        $user = $repository->select()->where('id', $userId)->fetchOne();

        return $user instanceof User && self::isOwner($user) ? $user : null;
    }

    private static function isOwner(User $user): bool
    {
        return !$user->isTemporary() && user()->userCan($user, 'admin.boss');
    }

    private static function bindCookie(): string
    {
        return request()->isSecure() ? '__Host-flute_recovery' : 'flute_recovery';
    }

    /** @param array{code: string, at: int, bind: string} $challenge */
    private static function isBound(array $challenge): bool
    {
        $bind = cookie(self::bindCookie());

        return is_string($bind) && $bind !== '' && hash_equals($challenge['bind'], hash('sha256', $bind));
    }

    /** @return array{code: string, at: int, bind: string}|null */
    private function challenge(): ?array
    {
        $challenge = session()->get(self::CHALLENGE);

        return (
            is_array($challenge)
            && is_string($challenge['code'] ?? null)
            && is_int($challenge['at'] ?? null)
            && is_string($challenge['bind'] ?? null)
                ? ['code' => $challenge['code'], 'at' => $challenge['at'], 'bind' => $challenge['bind']]
                : null
        );
    }

    /** @return array{id: string, at: int, user: ?int}|null */
    private function pass(): ?array
    {
        $pass = session()->get(self::PASS);

        if (!is_array($pass) || !is_string($pass['id'] ?? null) || !is_int($pass['at'] ?? null)) {
            return null;
        }

        if ($this->isOld($pass['at'])) {
            session()->remove(self::PASS);

            return null;
        }

        return [
            'id' => $pass['id'],
            'at' => $pass['at'],
            'user' => is_int($pass['user'] ?? null) ? $pass['user'] : null,
        ];
    }

    private function isOld(int $at): bool
    {
        return ( time() - $at ) >= self::TTL;
    }

    private function throttle(): void
    {
        throttler()->throttle(
            ['action' => 'owner_recovery', 'ip' => (string) request()->getClientIp()],
            self::ATTEMPTS,
            self::TTL,
            1,
            force: true,
        );
    }

    /** The trimmed text of the proof file; null unless it is a regular file itself (a link never counts). */
    private function readProof(): ?string
    {
        $path = self::path();
        clearstatcache(true, $path);
        $link = @lstat($path);

        if ($link === false || ( $link['mode'] & 0o170000 ) !== 0o100000) {
            return null;
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }

        try {
            $opened = fstat($handle);
            // The name could be swapped for a link between lstat and fopen: only the file lstat saw counts.
            if ($opened === false || $opened['ino'] !== $link['ino'] || $opened['dev'] !== $link['dev']) {
                return null;
            }

            $content = fread($handle, self::MAX_BYTES + 1);
        } finally {
            fclose($handle);
        }

        if (!is_string($content) || strlen($content) > self::MAX_BYTES) {
            return '';
        }

        return trim(str_starts_with($content, "\u{FEFF}") ? substr($content, 3) : $content);
    }

    private function removeFile(): void
    {
        if (@lstat(self::path()) !== false) {
            @unlink(self::path());
        }
    }

    private function tellOwners(User $recovered): void
    {
        $data = [
            'account' => (string) ( $recovered->login ?? $recovered->name ),
            'ip' => (string) request()->getClientIp(),
            'time' => date('d.m.Y H:i'),
        ];

        foreach ($this->owners() as $owner) {
            try {
                notify('core.owner_recovered', $owner, $data);
            } catch (Throwable $e) {
                logs()->warning('auth.owner_recovery.notify_failed', [
                    'user_id' => $owner->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
