<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Fixtures;

use Cycle\Annotated\Annotation\Entity;

#[Entity(table: 'bad')]
final class BadEntityFixture
{
}
