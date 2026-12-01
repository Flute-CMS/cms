<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Long-lived credential that obtains fresh access tokens; only its hash is stored.
 * Single-use: redeeming rotates both tokens, so a leaked refresh token dies at the client's next refresh.
 * Table name is explicit: Cycle would inflect OAuth* to o_auth_*.
 */
#[Entity(table: 'oauth_refresh_tokens')]
#[Table(indexes: [new Index(columns: ['token'], unique: true), new Index(columns: ['client_id'])])]
class OAuthRefreshToken extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(64)')]
    public string $token;

    #[Column(type: 'string(80)')]
    public string $clientId;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    /** The access token (PersonalAccessToken id) this refresh token is paired with. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $accessTokenId = null;

    /** @var list<string> */
    #[Column(type: 'json', typecast: 'json')]
    public array $scopes = [];

    #[Column(type: 'datetime')]
    public DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public static function hashToken(#[\SensitiveParameter] string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function findByPlainToken(#[\SensitiveParameter] string $plain): ?self
    {
        if ($plain === '') {
            return null;
        }

        $token = self::query()
            ->load(['user', 'user.roles', 'user.roles.permissions'])
            ->fetchOne(['token' => self::hashToken($plain)]);

        return $token instanceof self ? $token : null;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt->getTimestamp() <= time();
    }
}
