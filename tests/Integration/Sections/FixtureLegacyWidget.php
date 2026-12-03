<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Page\Widgets\AbstractWidget;

final class FixtureLegacyWidget extends AbstractWidget
{
    public static int $renders = 0;

    public function getName(): string
    {
        return 'FixtureLegacy';
    }

    public function getIcon(): string
    {
        return 'sl.linear.box';
    }

    public function render(array $settings): ?string
    {
        self::$renders++;

        return (
            '<div class="fixture-legacy-widget">FIXTURE-WIDGET:'
            . htmlspecialchars((string) ( $settings['text'] ?? '' ), ENT_QUOTES)
            . '</div>'
        );
    }
}
