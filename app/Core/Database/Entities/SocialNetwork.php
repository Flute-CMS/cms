<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use Flute\Core\Resilience\ProxyUrl;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['key'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class SocialNetwork extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $key;

    /** @var array<string, mixed> Decoded transparently by the JSON typecast. */
    #[Column(type: 'text', typecast: 'json')]
    public array $settings = [];

    #[Column(type: 'integer', default: 0)]
    public int $cooldownTime = 0;

    #[Column(type: 'boolean', default: true)]
    public bool $allowToRegister;

    #[Column(type: 'text')]
    public string $icon; // svg or png or icon

    #[Column(type: 'boolean', default: false)]
    public bool $enabled;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    public function getSettings(): array
    {
        $decoded = $this->settings;
        if (empty($decoded)) {
            return [];
        }

        $keys = isset($decoded['keys']) && is_array($decoded['keys']) ? $decoded['keys'] : [];

        if (isset($decoded['keys'])) {
            unset($decoded['keys']);
        }

        return array_merge($keys, $decoded);
    }

    public function getProxy(): ?string
    {
        $settings = $this->settings;

        return isset($settings['proxy']) && is_string($settings['proxy']) && $settings['proxy'] !== ''
            ? $settings['proxy']
            : null;
    }

    public function getGuzzleProxyConfig(): array
    {
        return ProxyUrl::guzzle($this->getProxy());
    }

    public function getCurlProxyOptions(): array
    {
        return ProxyUrl::curl($this->getProxy());
    }
}
