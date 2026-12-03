<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Security;

/** Public release keys compiled into the engine; a key verifies only the slugs its scope covers. */
final class ReleaseKeys
{
    public const PACKAGES_KEY = 'STLuWOJXZx/z+iy4YGduwhDfWfYV1Kdw0Tx/9Vx/6PA=';

    /** @var array<string, array{key: string, scope: string}> */
    public const KEYS = [
        'core-2026-11' => ['key' => '5y6C+wAJW2+oRy/PWCeDXq5JmTFDn1eUcrjVTLXc3xs=', 'scope' => 'core'],
        'core-backup-2026-11' => ['key' => 'VgtYKvBqk01TAd4KcLn19gXASIGcbf0kJyUbWP020OY=', 'scope' => 'core'],
        'packages-2026-11' => ['key' => self::PACKAGES_KEY, 'scope' => 'packages'],
    ];

    /** @param array<string, array{key: string, scope: string}> $keys */
    public function __construct(
        private readonly array $keys = self::KEYS,
    ) {
    }

    public function forSlug(string $keyId, string $slug): ?string
    {
        $entry = $this->keys[$keyId] ?? null;
        if ($entry === null || KeyScope::tryFrom($entry['scope'])?->covers($slug) !== true) {
            return null;
        }

        return $entry['key'];
    }

    public function has(string $keyId): bool
    {
        return isset($this->keys[$keyId]);
    }

    public function isEmpty(): bool
    {
        return $this->keys === [];
    }
}
