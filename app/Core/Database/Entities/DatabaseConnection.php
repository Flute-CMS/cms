<?php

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
 * @property string|null $mod Deprecated alias for $integration.
 */
#[Entity]
#[Table(indexes: [new Index(columns: ['integration', 'dbname'])])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class DatabaseConnection extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    /**
     * Integration key: what this database is for (e.g. "sourcebans"); not the game type, which is Server::$mod.
     */
    #[Column(type: 'string')]
    public string $integration;

    #[Column(type: 'string')]
    public string $dbname;

    /** @var array<string, mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $additional = null;

    #[BelongsTo(target: Server::class, nullable: true)]
    public ?Server $server = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    /** @return array<string, mixed> */
    public function getAdditional(): array
    {
        return $this->additional ?? [];
    }

    /**
     * Last handshake health, kept in the additional JSON: editing credentials rewrites it wholesale, so a changed connection reads as never checked.
     */
    public function recordCheck(bool $ok, ?string $error = null): void
    {
        $additional = $this->getAdditional();
        $additional['last_status'] = $ok ? 'ok' : 'error';
        $additional['last_error'] = $ok ? null : $error;
        $additional['last_checked_at'] = ( new DateTimeImmutable() )->format(DateTimeImmutable::ATOM);

        $this->additional = $additional;
        $this->save();
    }

    public function lastStatus(): ?string
    {
        $status = $this->getAdditional()['last_status'] ?? null;

        return is_string($status) && $status !== '' ? $status : null;
    }

    public function isBroken(): bool
    {
        return $this->lastStatus() === 'error';
    }

    public function lastError(): ?string
    {
        $error = $this->getAdditional()['last_error'] ?? null;

        return is_string($error) && $error !== '' ? $error : null;
    }

    public function lastCheckedAt(): ?DateTimeImmutable
    {
        $checked = $this->getAdditional()['last_checked_at'] ?? null;

        if (!is_string($checked) || $checked === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($checked);
        } catch (\Exception) {
            return null;
        }
    }

    /** @return mixed */
    public function __get(string $name)
    {
        if ($name === 'mod') {
            return $this->integration ?? null;
        }

        trigger_error(sprintf('Undefined property: %s::$%s', static::class, $name), E_USER_NOTICE);

        return null;
    }

    public function __set(string $name, mixed $value): void
    {
        if ($name === 'mod') {
            $this->integration = (string) $value;

            return;
        }

        $this->{$name} = $value;
    }

    public function __isset(string $name): bool
    {
        if ($name === 'mod') {
            return isset($this->integration);
        }

        return false;
    }
}
