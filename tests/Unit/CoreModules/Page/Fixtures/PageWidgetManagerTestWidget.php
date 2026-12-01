<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page\Fixtures;

use Flute\Core\Modules\Page\Widgets\AbstractWidget;

final class PageWidgetManagerTestWidget extends AbstractWidget
{
    public function getName(): string
    {
        return 'Test';
    }

    public function getIcon(): string
    {
        return 'ph.regular.test';
    }

    public function render(array $settings): ?string
    {
        return 'test';
    }
}
