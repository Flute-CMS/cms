<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;

#[Capability('bans', summary: 'Баны: выдача, снятие, проверка', module: 'Example')]
final class FakeBansCapability
{
    /** @var list<array{int, int}> */
    public array $banned = [];

    #[Method(permission: 'admin.bans.view', summary: 'Is this user banned right now')]
    public function isBanned(int $user): bool
    {
        return $this->banned !== [];
    }

    #[Method(permission: 'admin.bans', summary: 'Ban a user', writes: self::class, undo: true)]
    public function ban(int $user, string $reason, int $days = 30): string
    {
        $this->banned[] = [$user, $days];

        return $reason;
    }

    public function internalHelper(): string
    {
        return 'never reachable';
    }
}
