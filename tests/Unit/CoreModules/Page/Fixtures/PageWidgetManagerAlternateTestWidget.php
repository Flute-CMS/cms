<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page\Fixtures;

use Flute\Core\Modules\Page\Widgets\AbstractWidget;

final class PageWidgetManagerAlternateTestWidget extends AbstractWidget
{
    public function getName(): string
    {
        return 'Alternate';
    }

    public function getIcon(): string
    {
        return 'ph.regular.test';
    }

    public function render(array $settings): ?string
    {
        return 'alternate';
    }
}
