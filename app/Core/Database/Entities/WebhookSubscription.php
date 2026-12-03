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
use Flute\Core\Services\EncryptService;
use Flute\Core\Webhooks\WebhookEvents;

#[Entity(table: 'webhook_subscriptions')]
#[Table(indexes: [new Index(columns: ['user_id'])])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class WebhookSubscription extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(500)')]
    public string $url;

    /** @var list<string> */
    #[Column(type: 'json', typecast: 'json')]
    public array $events = [];

    /** AES-encrypted HMAC signing secret (~288 chars, never returned after creation). */
    #[Column(type: 'text')]
    public string $secret;

    #[Column(type: 'boolean', default: true)]
    public bool $active = true;

    /** `json` (signed event body) or `discord` (a message built by the core, unsigned). */
    #[Column(type: 'string(16)', default: 'json')]
    public string $format = 'json';

    #[BelongsTo(target: 'User', nullable: true)]
    public ?User $user = null;

    #[Column(type: 'integer', default: 0)]
    public int $failureCount = 0;

    #[Column(type: 'integer', nullable: true)]
    public ?int $lastStatus = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $lastError = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function subscribesTo(string $event): bool
    {
        return (
            $this->active
            && ( in_array(WebhookEvents::ANY, $this->events, true) || in_array($event, $this->events, true) )
        );
    }

    /** The address without its secret part: a Discord webhook URL ends in its token. */
    public function safeUrl(): string
    {
        return $this->format === 'json' ? $this->url : (string) preg_replace('#[^/]+$#', '…', $this->url);
    }

    public function signingSecret(): string
    {
        return EncryptService::decryptStored($this->secret, 'webhook signing secret') ?? '';
    }
}
