<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http\Fixtures;

use Flute\Core\Validator\FluteValidator;

final class NoFlashHttpValidator extends FluteValidator
{
    public function flashErrors(): void
    {
    }
}
