<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile\Fixtures\Surfaces;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\NameDecoration;
use Flute\Core\Modules\Profile\Values\Decoration;
use Flute\Core\Surfaces\Attributes\NameDecoration as NameDecorationAttribute;

#[NameDecorationAttribute]
final class ScannedNameDecoration implements NameDecoration
{
    public function preload(array $userIds): void
    {
    }

    public function provide(User $user): ?Decoration
    {
        return null;
    }
}
