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

#[Entity(table: 'oauth_auth_codes')]
#[Table(indexes: [new Index(columns: ['code'], unique: true), new Index(columns: ['client_id'])])]
class OAuthAuthCode extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(64)')]
    public string $code;

    #[Column(type: 'string(80)')]
    public string $clientId;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[Column(type: 'string')]
    public string $redirectUri;

    /** @var list<string> */
    #[Column(type: 'json', typecast: 'json')]
    public array $scopes = [];

    #[Column(type: 'string', nullable: true)]
    public ?string $codeChallenge = null;

    #[Column(type: 'string(10)', nullable: true)]
    public ?string $codeChallengeMethod = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public static function hashCode(string $plainCode): string
    {
        return hash('sha256', $plainCode);
    }

    public static function findByPlainCode(string $plainCode): ?self
    {
        if ($plainCode === '') {
            return null;
        }

        $code = self::query()
            ->load(['user', 'user.roles', 'user.roles.permissions'])
            ->fetchOne(['code' => self::hashCode($plainCode)]);

        return $code instanceof self ? $code : null;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt->getTimestamp() <= time();
    }
}
