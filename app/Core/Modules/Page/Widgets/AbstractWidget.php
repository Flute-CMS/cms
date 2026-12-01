<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Widgets;

use Flute\Core\Modules\Page\Widgets\Contracts\WidgetInterface;

abstract class AbstractWidget implements WidgetInterface
{
    abstract public function getName(): string;

    abstract public function getIcon(): string;

    public function getSettings(): array
    {
        return [];
    }

    abstract public function render(array $settings): ?string;

    /**
     * @param array $settings The current settings of the widget
     */
    public function renderSettingsForm(array $settings): string|bool
    {
        return false;
    }

    /**
     * @param array $input The settings to validate
     * @return true|array True if validation passes, array of errors otherwise
     */
    public function validateSettings(array $input)
    {
        return true;
    }

    public function hasSettings(): bool
    {
        return false;
    }

    public function saveSettings(array $input): array
    {
        return [];
    }

    public function getDefaultWidth(): int
    {
        return 6;
    }

    public function getMinWidth(): int
    {
        return 2;
    }

    public function getButtons(): array
    {
        return [];
    }

    public function handleAction(string $action, ?string $widgetId = null): array
    {
        return [];
    }

    public function getCacheTime(): int
    {
        return 0;
    }

    public function getCategory(): string
    {
        return 'general';
    }

    public function getDescription(): string
    {
        return '';
    }
}
