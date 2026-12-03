<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;
use Flute\Core\Ai\Capabilities\Change;

#[Capability('users', summary: 'Пользователи: поиск и покупки')]
final class FakeUsersCapability
{
    /** @var list<int> */
    public array $banned = [];

    #[Method(permission: 'admin.users.view', summary: 'Buyers in a period')]
    public function buyers(string $from, string $to): array
    {
        return [
            ['id' => 1, 'name' => 'Alice', 'total' => 500],
            ['id' => 2, 'name' => 'Bob', 'total' => 120],
            ['id' => 3, 'name' => 'Carol', 'total' => 900],
        ];
    }

    #[Method(permission: 'admin.users', summary: 'Ban a user', writes: self::class, undo: true)]
    public function ban(int $id, string $reason): Change
    {
        $this->banned[] = $id;

        return Change::updated(
            self::class,
            $id,
            ['banned' => false, 'reason' => null],
            ['banned' => true, 'reason' => $reason],
            "ban #{$id}",
        );
    }
}
