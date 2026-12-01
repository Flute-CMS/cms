<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Controllers\Concerns;

use Flute\Core\Modules\Page\Widgets\Contracts\WidgetInterface;
use Flute\Core\Support\FluteRequest;

trait HandlesWidgetRendering
{
    private function renderWidgetCached(WidgetInterface $widget, string $widgetName, array $settings): ?string
    {
        return $this->widgetManager->renderCached($widget, $widgetName, $settings);
    }

    private function resolveWidgetSettings(WidgetInterface $widget, mixed $requestSettings): array
    {
        if (!$widget->hasSettings()) {
            return [];
        }

        if ($requestSettings instanceof FluteRequest) {
            $requestSettings = $requestSettings->input('settings', $requestSettings->input());
        }

        if ($requestSettings === null || $requestSettings === '') {
            return $widget->getSettings();
        }

        if (is_string($requestSettings)) {
            $decoded = json_decode($requestSettings, true);

            return is_array($decoded) ? $decoded : $widget->getSettings();
        }

        if (is_array($requestSettings)) {
            return $requestSettings;
        }

        return $widget->getSettings();
    }
}
