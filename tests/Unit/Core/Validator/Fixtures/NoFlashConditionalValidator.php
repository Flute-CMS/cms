<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator\Fixtures;

use Flute\Core\Validator\FluteValidator;

final class NoFlashConditionalValidator extends FluteValidator
{
    public function flashErrors(): void
    {
    }
}
