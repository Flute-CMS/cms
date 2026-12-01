<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Fixtures;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Entity;

#[Entity]
final class GoodEntityFixture extends ActiveRecord
{
}
