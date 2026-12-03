<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;
use Throwable;

/**
 * A user-owned bearer token for the versioned REST API; only its sha256 hash is stored, so a database leak never yields a usable token.
 *
 * Abilities narrow, never widen: a token can only do what its owner may do AND what the ability list permits.
 */
#[Entity]
#[Table(indexes: [
    new Index(columns: ['token'], unique: true),
    new Index(columns: ['user_id']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class PersonalAccessToken extends ActiveRecord
{
    /** Wildcard ability granting every user-scoped action the owner may perform. */
    public const ABILITY_ALL = '*';

    private const LAST_USED_TOUCH_TTL = 60;

    /** @var array<string,int> */
    private static array $lastUsedTouches = [];

    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'string(64)')]
    public string $token;

    /**
     * Granted abilities, e.g. ['profile:read', 'balance:read']. ['*'] grants all.
     *
     * @var list<string>
     */
    #[Column(type: 'json', typecast: 'json')]
    public array $abilities = [self::ABILITY_ALL];

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $lastUsedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $expiresAt = null;

    #[Column(type: 'string(45)', nullable: true)]
    public ?string $createdIp = null;

    #[Column(type: 'string(45)', nullable: true)]
    public ?string $lastUsedIp = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $userAgent = null;

    /** The OAuth client this token was issued to (null = direct login / self-service). */
    #[Column(type: 'string(80)', nullable: true)]
    public ?string $clientId = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public static function hashPlainToken(#[\SensitiveParameter] string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * Resolves a plaintext token with owner and roles eager-loaded; an expired token is returned, the caller checks isExpired().
     */
    public static function findByPlainToken(#[\SensitiveParameter] string $plainToken): ?self
    {
        if ($plainToken === '') {
            return null;
        }

        $token = self::query()
            ->load(['user', 'user.roles', 'user.roles.permissions', 'user.blocksReceived'])
            ->where(['token' => self::hashPlainToken($plainToken)])
            ->fetchOne();

        return $token instanceof self ? $token : null;
    }

    /** @return list<string> */
    public function abilityList(): array
    {
        return array_values(array_filter($this->abilities, 'is_string'));
    }

    public function hasAbility(string $ability): bool
    {
        $granted = $this->abilityList();

        if (in_array(self::ABILITY_ALL, $granted, true)) {
            return true;
        }

        return in_array($ability, $granted, true);
    }

    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->getTimestamp() <= time();
    }

    public function updateLastUsed(?string $ip = null, int $throttleSeconds = self::LAST_USED_TOUCH_TTL): void
    {
        if ($throttleSeconds > 0 && $this->recentlyTouched($throttleSeconds)) {
            return;
        }

        $now = new DateTimeImmutable();
        $this->lastUsedAt = $now;

        if ($ip !== null && $ip !== '') {
            $this->lastUsedIp = mb_substr($ip, 0, 45);
        }

        try {
            $this->saveOrFail();
        } catch (Throwable $e) {
            logs()->warning('api.pat.touch_failed: ' . $e->getMessage());

            return;
        }

        $this->rememberTouch($now->getTimestamp(), $throttleSeconds);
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
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — without the marker the next request writes it again.
        }
    }

    private function touchCacheKey(): string
    {
        return 'api_pat.last_used_touch.' . ( $this->id ?? md5($this->token) );
    }
}
