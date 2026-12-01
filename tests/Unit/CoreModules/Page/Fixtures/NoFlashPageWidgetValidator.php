<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page\Fixtures;

use Flute\Core\Validator\FluteValidator;

final class NoFlashPageWidgetValidator extends FluteValidator
{
    public function flashErrors(): void
    {
    }
}
