<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Authorization\Fixtures;

/**
 * Stub module provider exposing declarations via a static permissions() method.
 */
final class PermissionSyncStubProvider
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function permissions(): array
    {
        return [
            ['name' => 'shop.refunds.issue', 'group' => 'commerce'],
        ];
    }
}
