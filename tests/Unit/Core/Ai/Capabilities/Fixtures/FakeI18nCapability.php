<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai\Capabilities\Fixtures;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;

#[Capability('i18n', summary: 'Переводы интерфейса')]
final class FakeI18nCapability
{
    #[Method(summary: 'Locales installed on this site')]
    public function locales(): array
    {
        return ['ru', 'en'];
    }
}
