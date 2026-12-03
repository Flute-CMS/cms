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

/**
 * A third-party app that may sign users in through this CMS; public clients (native, SPA) carry no secret and MUST use PKCE.
 */
#[Entity(table: 'oauth_clients')]
#[Table(indexes: [new Index(columns: ['client_id'], unique: true)])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class OAuthClient extends ActiveRecord
{
    private const SECRET_PREFIX = 'sha256:';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(80)')]
    public string $clientId;

    /** sha256 of the client secret; null for public (PKCE-only) clients. */
    #[Column(type: 'string', nullable: true)]
    public ?string $secret = null;

    #[Column(type: 'string')]
    public string $name;

    /** @var list<string> */
    #[Column(type: 'json', typecast: 'json')]
    public array $redirectUris = [];

    /** @var list<string> */
    #[Column(type: 'json', typecast: 'json')]
    public array $scopes = [];

    /** @var list<string> allowed grant types */
    #[Column(type: 'json', typecast: 'json')]
    public array $grants = ['authorization_code', 'refresh_token'];

    #[Column(type: 'boolean', default: true)]
    public bool $confidential = true;

    #[BelongsTo(target: 'User', nullable: true)]
    public ?User $user = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public static function hashSecret(string $plainSecret): string
    {
        return self::SECRET_PREFIX . hash('sha256', $plainSecret);
    }

    public static function findByClientId(string $clientId): ?self
    {
        if ($clientId === '') {
            return null;
        }

        $client = self::findOne(['client_id' => $clientId]);

        return $client instanceof self ? $client : null;
    }

    public function verifySecret(string $plainSecret): bool
    {
        if ($this->secret === null) {
            return false;
        }

        return hash_equals($this->secret, self::hashSecret($plainSecret));
    }

    /** A client saved before the scheme check still never sends a visitor to `javascript:` or plain remote http. */
    public function allowsRedirect(string $uri): bool
    {
        return in_array($uri, $this->redirectUris, true) && self::isSafeRedirect($uri);
    }

    /** https anywhere, plain http only on this machine, a native app's own scheme; never a scheme that runs code. */
    public static function isSafeRedirect(string $uri): bool
    {
        $scheme = strtolower((string) parse_url($uri, PHP_URL_SCHEME));
        if ($scheme === '' || in_array($scheme, ['javascript', 'data', 'vbscript', 'file'], true)) {
            return false;
        }

        $host = strtolower(trim((string) parse_url($uri, PHP_URL_HOST), '[]'));

        return $scheme !== 'http' || in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    public function allowsGrant(string $grant): bool
    {
        return in_array($grant, $this->grants, true);
    }

    public function isPublic(): bool
    {
        return $this->secret === null || !$this->confidential;
    }

    /**
     * @param list<string> $requested
     * @return list<string>
     */
    public function filterScopes(array $requested): array
    {
        return array_values(array_intersect($requested, $this->scopes));
    }
}
