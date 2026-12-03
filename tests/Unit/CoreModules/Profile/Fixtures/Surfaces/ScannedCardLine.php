<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserCardLine;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Surfaces\Attributes\UserCardLine as UserCardLineAttribute;

#[UserCardLineAttribute(order: 10, permission: 'scan.view')]
final class ScannedCardLine implements UserCardLine
{
    public function provide(User $subject, ?User $viewer): ?CardLine
    {
        return new CardLine('Scanned', 'yes');
    }
}
