<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Widgets\Contracts;

interface WidgetInterface
{
    public function getName(): string;

    public function getIcon(): string;

    public function getSettings(): array;

    public function render(array $settings): ?string;

    /**
     * @param array $settings The current settings of the widget
     */
    public function renderSettingsForm(array $settings): string|bool;

    /**
     * @param array $input The settings to validate
     * @return true|array True if validation passes, array of errors otherwise
     */
    public function validateSettings(array $input);

    public function saveSettings(array $input): array;

    public function getDefaultWidth(): int;

    public function getMinWidth(): int;

    public function hasSettings(): bool;

    public function getButtons(): array;

    public function handleAction(string $action, ?string $widgetId = null): array;

    public function getCategory(): string;
}
