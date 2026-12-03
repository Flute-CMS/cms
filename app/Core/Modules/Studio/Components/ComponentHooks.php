<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Renderer\LiveRefresh;

/**
 * The data-* hooks authored markup may carry and the values each takes. `data-lx-*` are run by
 * studio-component-behaviours.js; `data-fs-until|unit|after` (countdown, layout.js) and `data-lightbox`
 * (the kit viewer) are the engine's own hooks, whose scripts are on every page with blocks.
 */
final class ComponentHooks
{
    public const NAMES = [
        'data-lx-live',
        'data-lx-toggle',
        'data-lx-target',
        'data-lx-dialog',
        'data-lx-count',
        'data-copy',
        'data-copy-label',
        'data-lx-tabs',
        'data-lx-tab',
        'data-lx-panel',
        'data-lx-carousel',
        'data-lx-track',
        'data-lx-prev',
        'data-lx-next',
        'data-lx-embed',
        'data-lx-video',
        'data-lx-play',
        'data-lx-marquee',
        'data-lx-enter',
        'data-fs-until',
        'data-fs-unit',
        'data-fs-after',
        'data-lightbox',
    ];

    public const EMBEDS = ['youtube', 'twitch', 'vk', 'rutube'];

    /** MotionSpec::ENTER without `stagger`, which needs the block's own item slots. */
    public const ENTRANCES = ['fade-up', 'fade', 'scale-in', 'slide-left', 'slide-right'];

    private const SLOT = '/^\{\{\s*[a-z][a-z0-9_]*\s*\}\}$/';

    // With an offset: a countdown ends at the same moment for every visitor.
    private const MOMENT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})$/';

    /** The lint reason when the value is refused, null when the hook is kept. */
    public static function refusal(string $name, string $value): ?string
    {
        $slot = preg_match(self::SLOT, $value) === 1;
        $ok = match ($name) {
            'data-lx-live' => $slot || in_array($value, LiveRefresh::INTERVALS, true),
            'data-lx-embed' => $slot || in_array($value, self::EMBEDS, true),
            'data-lx-enter' => in_array($value, self::ENTRANCES, true),
            'data-lx-marquee' => in_array($value, ['', 'slow', 'fast'], true),
            'data-fs-until' => $slot || preg_match(self::MOMENT, $value) === 1,
            'data-fs-unit' => in_array($value, ['d', 'h', 'm', 's'], true),
            'data-fs-after' => $value === '',
            default => $slot || preg_match('/^[a-z0-9_-]{0,40}$/i', $value) === 1,
        };

        return match (true) {
            $ok => null,
            $name === 'data-lx-live' => 'live_interval',
            default => 'value',
        };
    }

    /**
     * An entrance is motion.css / motion.js keyed on `data-fs-enter`: the authored `data-lx-enter` gets that twin,
     * and `ComponentBehaviours::assets()` brings the motion runtime along.
     */
    public static function mirror(\DOMElement $element): void
    {
        if ($element->hasAttribute('data-lx-enter')) {
            $element->setAttribute('data-fs-enter', $element->getAttribute('data-lx-enter'));
        }
    }

    /** The twin written by mirror() passes a later clean; one written by hand without its hook does not. */
    public static function isTwin(\DOMElement $element, string $name, string $value): bool
    {
        return (
            $name === 'data-fs-enter'
            && $value === $element->getAttribute('data-lx-enter')
            && self::refusal('data-lx-enter', $value) === null
        );
    }
}
