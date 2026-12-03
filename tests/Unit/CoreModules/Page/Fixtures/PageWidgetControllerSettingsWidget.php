<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Page\Fixtures;

use Flute\Core\Modules\Page\Widgets\AbstractWidget;

final class PageWidgetControllerSettingsWidget extends AbstractWidget
{
    public function getName(): string
    {
        return 'Settings';
    }

    public function getIcon(): string
    {
        return 'ph.regular.test';
    }

    public function hasSettings(): bool
    {
        return true;
    }

    public function getSettings(): array
    {
        return [
            'title' => 'Default title',
        ];
    }

    public function renderSettingsForm(array $settings): string|bool
    {
        return (
            '<input name="title" value="' . htmlspecialchars((string) ( $settings['title'] ?? '' ), ENT_QUOTES) . '">'
        );
    }

    public function render(array $settings): ?string
    {
        return '<section>' . htmlspecialchars((string) ( $settings['title'] ?? '' ), ENT_QUOTES) . '</section>';
    }
}
