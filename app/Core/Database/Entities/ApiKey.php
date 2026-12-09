<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\ManyToMany;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;
use Throwable;

#[Entity]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ApiKey extends ActiveRecord
{
    private const HASH_PREFIX = 'sha256:';

    private const LAST_USED_TOUCH_TTL = 60;

    /** @var array<string,int> */
    private static array $lastUsedTouches = [];

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $key;

    #[Column(type: 'string')]
    public string $name;

    /** Last characters of the plaintext, so an admin can match a stored key to the one a script holds. */
    #[Column(type: 'string(8)', nullable: true)]
    public ?string $hint = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $lastUsedAt = null;

    /**
     * Disabled keys stay listed but authenticate nothing: findByPlainKey() refuses them.
     */
    #[Column(type: 'boolean', default: true)]
    public bool $isActive = true;

    #[ManyToMany(target: Permission::class, through: ApiKeyPermission::class)]
    public array $permissions = [];

    /**
     * Granular API scopes granted to this key, e.g. ['users:read', 'config.app:write'].
     * Null means the key predates the scope model (legacy) — the versioned REST
     * API refuses such keys; only explicitly-granted scopes open api/v1 routes.
     *
     * @var list<string>|null
     */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $scopes = null;

    /**
     * The OAuth client this key was minted for via the client_credentials grant
     * (null = a hand-created admin API key). Lets an operator trace/revoke every
     * machine token a given integration holds.
     */
    #[Column(type: 'string(80)', nullable: true)]
    public ?string $clientId = null;

    /**
     * The admin who minted or last regenerated the key (the one who saw its plaintext): their live rank bounds what it may do to roles
     * and accounts. Null (a client key, or one minted before owners were kept) has no rank.
     */
    #[Column(type: 'integer', nullable: true)]
    public ?int $ownerId = null;

    /** @return list<string> */
    public function scopeList(): array
    {
        return is_array($this->scopes) ? array_values(array_filter($this->scopes, 'is_string')) : [];
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopeList(), true);
    }

    public function getPermissions(): array
    {
        return array_map(static fn(Permission $permission) => [
            'id' => $permission->id,
            'name' => $permission->name,
            'description' => $permission->desc,
        ], $this->permissions);
    }

    public function addPermission(Permission $permission): void
    {
        if (!in_array($permission, $this->permissions, true)) {
            $this->permissions[] = $permission;
        }
    }

    public function hasPermissionByName(string $permissionName): bool
    {
        if ($permissionName !== 'admin.boss') {
            $isBoss = collect($this->permissions)->contains(static fn(Permission $p) => $p->name === 'admin.boss');
            if ($isBoss) {
                return true;
            }
        }

        return collect($this->permissions)
            ->contains(static fn(Permission $permission) => $permission->name === $permissionName);
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function removePermission(Permission $permission): void
    {
        $this->permissions = array_filter($this->permissions, static fn($p) => $p !== $permission);
    }

    public function updateLastUsed(int $throttleSeconds = self::LAST_USED_TOUCH_TTL): void
    {
        if ($throttleSeconds > 0 && $this->recentlyTouched($throttleSeconds)) {
            return;
        }

        $now = new DateTimeImmutable();
        $this->lastUsedAt = $now;
        $this->saveOrFail();
        $this->rememberTouch($now->getTimestamp(), $throttleSeconds);
    }

    public function assignPlainKey(string $plainKey): void
    {
        $this->key = self::hashPlainKey($plainKey);
        $this->hint = substr($plainKey, -4);
    }

    public static function hashPlainKey(string $plainKey): string
    {
        return self::HASH_PREFIX . hash('sha256', $plainKey);
    }

    /**
     * Resolve a key from its plaintext. A disabled key resolves to null — the
     * caller then sees an unknown token, which is the intended semantics of the
     * admin toggle (no legacy-hash rewrite happens for it either).
     */
    public static function findByPlainKey(string $plainKey, bool $migrateLegacy = false): ?self
    {
        if ($plainKey === '') {
            return null;
        }

        $apiKey = self::findOne(['key' => self::hashPlainKey($plainKey)]);
        if ($apiKey instanceof self) {
            return $apiKey->isActive ? $apiKey : null;
        }

        $legacyHash = hash('sha256', $plainKey);
        $apiKey = self::findOne(['key' => $legacyHash]);
        if ($apiKey instanceof self) {
            if (!$apiKey->isActive) {
                return null;
            }

            if ($migrateLegacy) {
                $apiKey->assignPlainKey($plainKey);
                $apiKey->saveOrFail();
            }

            return $apiKey;
        }

        if (self::looksLikeStoredHash($plainKey)) {
            return null;
        }

        $apiKey = self::findOne(['key' => $plainKey]);
        if (!$apiKey instanceof self || !$apiKey->isActive) {
            return null;
        }

        if ($migrateLegacy) {
            $apiKey->assignPlainKey($plainKey);
            $apiKey->saveOrFail();
        }

        return $apiKey;
    }

    public static function looksLikeStoredHash(string $value): bool
    {
        return str_starts_with($value, self::HASH_PREFIX) || preg_match('/^[a-f0-9]{64}$/i', $value) === 1;
    }

    private function recentlyTouched(int $throttleSeconds): bool
    {
        $now = time();

        if ($this->lastUsedAt && ( $now - $this->lastUsedAt->getTimestamp() ) < $throttleSeconds) {
            return true;
        }

        $key = $this->touchCacheKey();
        $lastTouched = self::$lastUsedTouches[$key] ?? 0;
        if ($lastTouched > 0 && ( $now - $lastTouched ) < $throttleSeconds) {
            return true;
        }

        if (!function_exists('cache')) {
            return false;
        }

        try {
            $cached = (int) cache()->get($key, 0);

            return $cached > 0 && ( $now - $cached ) < $throttleSeconds;
        } catch (Throwable) {
            return false;
        }
    }

    private function rememberTouch(int $timestamp, int $ttl): void
    {
        $key = $this->touchCacheKey();
        self::$lastUsedTouches[$key] = $timestamp;

        if (!function_exists('cache')) {
            return;
        }

        try {
            cache()->set($key, $timestamp, max(1, $ttl));
        } catch (Throwable $e) {
            unset($e);
        }
    }

    private function touchCacheKey(): string
    {
        return 'api_key.last_used_touch.' . ( $this->id ?? md5($this->key) );
    }
}
