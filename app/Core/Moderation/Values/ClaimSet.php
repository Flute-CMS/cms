<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Values;

/** Every record in work at one moment, read once per request by {@see \Flute\Core\Moderation\InboxClaims::active()}. */
final class ClaimSet
{
    /**
     * @param array<string, array<string, int>> $holders source => item id => user id
     * @param array<string, array<string, int>> $touched source => item id => unix time of the holder's last look
     */
    public function __construct(
        private readonly array $holders = [],
        private readonly array $touched = [],
    ) {
    }

    public function touchedAt(string $source, string $id): ?int
    {
        return $this->touched[$source][$id] ?? null;
    }

    public function holder(string $source, string $id): ?int
    {
        return $this->holders[$source][$id] ?? null;
    }

    /** @return array<string, int> item id => user id, the source's records in work */
    public function in(string $source): array
    {
        return $this->holders[$source] ?? [];
    }

    /** @return list<array{source: string, id: string}> */
    public function of(int $userId): array
    {
        $mine = [];
        foreach ($this->holders as $source => $items) {
            foreach ($items as $id => $holder) {
                if ($holder === $userId) {
                    $mine[] = ['source' => (string) $source, 'id' => (string) $id];
                }
            }
        }

        return $mine;
    }

    /** @return list<string> ids of the source's records someone else is working */
    public function foreign(string $source, int $userId): array
    {
        return array_map(
            'strval',
            array_keys(array_filter(
                $this->holders[$source] ?? [],
                static fn(int $holder): bool => $holder !== $userId,
            )),
        );
    }

    /** @return list<int> */
    public function userIds(): array
    {
        return array_values(array_unique(array_merge(...array_map('array_values', array_values($this->holders)))));
    }
}
