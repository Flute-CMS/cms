<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;
use Flute\Core\Ai\Capabilities\Change;

#[Capability('shelf', summary: 'Test shelf')]
final class FakeShelfCapability
{
    /**
     * @param list<array{id: int, label?: string, hidden?: bool}> $items
     */
    #[Method(permission: ['shelf.write', 'admin.shelf'], summary: 'Reorder', writes: Change::FILE)]
    public function reorder(array $items): int
    {
        return count($items);
    }
}
