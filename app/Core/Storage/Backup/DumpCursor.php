<?php

declare(strict_types = 1);

namespace Flute\Core\Storage\Backup;

/**
 * Where a chunked dump stands; kept in the update journal between requests. `bytes` is the dump file's length
 * after the last finished step: a step killed mid-write is cut back to it before the dump goes on.
 */
final class DumpCursor
{
    /**
     * @param list<string> $tables
     * @param string|null $lastKey primary key of the last row written; null before the table's definition is
     */
    public function __construct(
        public readonly string $file,
        public readonly array $tables,
        public readonly int $index = 0,
        public readonly ?string $lastKey = null,
        public readonly bool $done = false,
        public readonly int $bytes = 0,
    ) {
    }

    /** @return array{file: string, tables: list<string>, index: int, lastKey: ?string, done: bool, bytes: int} */
    public function toArray(): array
    {
        return [
            'file' => $this->file,
            'tables' => $this->tables,
            'index' => $this->index,
            'lastKey' => $this->lastKey,
            'done' => $this->done,
            'bytes' => $this->bytes,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ( $data['file'] ?? '' ),
            array_values(array_map(strval(...), (array) ( $data['tables'] ?? [] ))),
            (int) ( $data['index'] ?? 0 ),
            isset($data['lastKey']) ? (string) $data['lastKey'] : null,
            (bool) ( $data['done'] ?? false ),
            (int) ( $data['bytes'] ?? 0 ),
        );
    }
}
