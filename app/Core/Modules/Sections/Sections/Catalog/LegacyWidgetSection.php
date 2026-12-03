<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Page\Services\WidgetManager;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Support\VisibilityGate;

/**
 * Legacy widget block: opaque payload {widget, settings, conditions, permissions}; WidgetManager is called only here.
 * Studio shows a placeholder and a missing widget fails soft; gating matches the page conditions and permissions.
 *
 * ttl=0: widget output may be user-specific — must not enter the shared data
 * cache (DataPolicy invariant); anonymous page-cache stays correct because
 * auth-cookie requests bypass it (PageCacheStore).
 */
final class LegacyWidgetSection extends Section
{
    public static function key(): string
    {
        return 'legacy-widget';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.legacy_widget.label',
            icon: 'sl.linear.box',
            category: 'legacy',
            dataPolicy: new DataPolicy(editorMode: DataPolicy::EDITOR_PLACEHOLDER, ttl: 0, failSoft: true),
        );
    }

    /** Opaque payload: no field schema; settings belong to the converter. */
    public static function fields(): array
    {
        return [];
    }

    public static function opaqueSettings(): bool
    {
        return true;
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::WIDTH, AxisSchema::RHYTHM, AxisSchema::SURFACE, AxisSchema::DIVIDER);
    }

    public static function view(): string
    {
        return 'sections::sections.legacy-widget';
    }

    /** Studio/preview: widget name + missing flag; live widget is not executed. */
    public static function placeholderData(array $settings): array
    {
        $widget = self::widgetName($settings);
        $missing = true;
        if ($widget !== '') {
            try {
                /** @var WidgetManager $widgets */
                $widgets = app(WidgetManager::class);
                $missing = $widgets->getWidget($widget) === null;
            } catch (\Throwable) {
                $missing = true;
            }
        }

        return ['placeholder' => true, 'widget' => $widget, 'missing' => $missing];
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        if ($this->isGated($settings)) {
            return ['hidden' => true];
        }

        $widget = self::widgetName($settings);
        if ($widget === '') {
            return ['missing' => true];
        }

        try {
            /** @var WidgetManager $widgets */
            $widgets = app(WidgetManager::class);
            $instance = $widgets->getWidget($widget);
            if ($instance === null) {
                return ['missing' => true]; // fail-soft: module/widget removed
            }

            $inner = $instance->render(is_array($settings['settings'] ?? null) ? $settings['settings'] : []);
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.legacy_widget_failed', [
                'widget' => $widget,
                'error' => $e->getMessage(),
            ]);

            return ['missing' => true];
        }

        return ['html' => (string) $inner];
    }

    private static function widgetName(array $settings): string
    {
        $name = $settings['widget'] ?? null; // @mago-expect analysis:mixed-assignment — raw snapshot

        return is_string($name) ? trim($name) : '';
    }

    /**
     * Parity with HandlesPageRendering::isBlockHiddenByConditions (auth/roles/device)
     * + page.permissions middleware (any-match, admin.boss bypass).
     */
    private function isGated(array $settings): bool
    {
        $rules = is_array($settings['conditions'] ?? null) ? $settings['conditions'] : [];
        $rules['permissions'] = $settings['permissions'] ?? null;

        return VisibilityGate::gated($rules);
    }
}
