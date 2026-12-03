<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities;

/**
 * What one write did, in a form that can be replayed backwards.
 *
 * A mutating method returns this; undo restores `before` over the record (null = created or deleted).
 */
final class Change implements \JsonSerializable
{
    /**
     * Entity sentinel for a file change: recordId is its absolute path; both sides carry its bytes.
     *
     * Bytes spill to disk, not a column: JSON-escaped Cyrillic overflows a TEXT column.
     */
    public const FILE = '@file';

    /**
     * Entity sentinel for a module lifecycle step: recordId is the module key.
     * Undo drives the module actions, not a row write: enabling also runs migrations and routes.
     */
    public const MODULE = '@module';

    /**
     * Operations undone by another domain operation, not a row write; before/after carry the inverse's data.
     *
     * BALANCE: user id, after `{delta, key}` — undone by the opposite ledger entry.
     * USER_ROLE: user id, `{role_id, expires_at}` per side (null = no role).
     * PLAYER_MERGE: merge id — undone by {@see \Flute\Core\Players\PlayerMergeService::unmerge()}.
     * REDIRECT: redirect id, `{from, to, status}` per side (null = no rule).
     * THEME: theme key, `{active}` = the key active on that side.
     */
    public const BALANCE = '@balance';

    public const USER_ROLE = '@user-role';

    public const PLAYER_MERGE = '@player-merge';

    public const REDIRECT = '@redirect';

    public const THEME = '@theme';

    /**
     * @param string                    $entity entity class, or a sentinel naming a domain operation
     *                                           (`self::FILE`, `self::BALANCE`, a module's own `'@…'`)
     * @param array<string, mixed>|null $before null = the record did not exist
     * @param array<string, mixed>|null $after  null = the record was deleted
     */
    public function __construct(
        public readonly string $entity,
        public readonly int|string|null $recordId,
        public readonly ?array $before,
        public readonly ?array $after,
        public readonly string $label = '',
    ) {
    }

    /** @param array<string, mixed> $after */
    public static function created(string $entity, int|string|null $id, array $after, string $label = ''): self
    {
        return new self($entity, $id, null, $after, $label);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public static function updated(
        string $entity,
        int|string $id,
        array $before,
        array $after,
        string $label = '',
    ): self {
        return new self($entity, $id, $before, $after, $label);
    }

    /** @param array<string, mixed> $before */
    public static function deleted(string $entity, int|string $id, array $before, string $label = ''): self
    {
        return new self($entity, $id, $before, null, $label);
    }

    /**
     * A file that was written, created or removed.
     *
     * @param string      $path   absolute path
     * @param string|null $before contents before the write, null = it did not exist
     * @param string|null $after  contents after the write, null = it was deleted
     */
    public static function file(string $path, ?string $before, ?string $after, string $label = ''): self
    {
        return new self(
            self::FILE,
            $path,
            $before === null ? null : ['contents' => $before],
            $after === null ? null : ['contents' => $after],
            $label === '' ? $path : $label,
        );
    }

    public function isFile(): bool
    {
        return $this->entity === self::FILE;
    }

    /**
     * What a caller reading the result sees (an API response, a script's output): never `before`/`after`,
     * which for a config file are its whole contents, secrets included. The journal reads the properties.
     *
     * @return array{entity: string, id: int|string|null, label: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'entity' => $this->entity,
            'id' => $this->isFile() ? null : $this->recordId,
            'label' => $this->label,
        ];
    }
}
