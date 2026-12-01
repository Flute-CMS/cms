<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

/**
 * Animation presets of one node: how it appears on scroll, how it answers the
 * pointer, and a parallax background. Only named presets — never a free value —
 * so the stored shape is the whole contract: `{enter?, hover?, parallax?,
 * duration?, delay?}`. Defaults (`normal`, `none`) are not stored.
 *
 * The public runtime (motion.css + motion.js) is attached once per request and
 * only when some rendered node carries a preset: a page without animations
 * ships no motion code at all.
 */
final class MotionSpec
{
    public const ENTER = ['fade-up', 'fade', 'scale-in', 'slide-left', 'slide-right', 'stagger'];

    public const HOVER = ['lift', 'highlight', 'zoom'];

    public const DURATION = ['fast', 'normal', 'slow'];

    public const DELAY = ['none', 'short', 'long'];

    public const ASSETS_ATTRIBUTE = 'sections.motion.emitted';

    private const ASSETS = [
        'Core/Modules/Sections/Resources/assets/motion.css',
        'Core/Modules/Sections/Resources/assets/motion.js',
    ];

    /** @return array{enter?: string, hover?: string, parallax?: true, duration?: string, delay?: string} */
    public static function normalize(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $clean = [];
        $enter = self::pick($raw['enter'] ?? null, self::ENTER);
        $hover = self::pick($raw['hover'] ?? null, self::HOVER);

        if ($enter !== null) {
            $clean['enter'] = $enter;

            $duration = self::pick($raw['duration'] ?? null, self::DURATION);
            if ($duration !== null && $duration !== 'normal') {
                $clean['duration'] = $duration;
            }

            $delay = self::pick($raw['delay'] ?? null, self::DELAY);
            if ($delay !== null && $delay !== 'none') {
                $clean['delay'] = $delay;
            }
        }

        if ($hover !== null) {
            $clean['hover'] = $hover;
        }

        if (( $raw['parallax'] ?? false ) === true || ( $raw['parallax'] ?? null ) === '1') {
            $clean['parallax'] = true;
        }

        return $clean;
    }

    /** Root attributes of the node; every value comes from a whitelist, so nothing needs escaping. */
    public static function attributes(array $motion): string
    {
        $clean = self::normalize($motion);
        $out = '';

        foreach (['enter', 'hover', 'duration', 'delay'] as $key) {
            $value = $clean[$key] ?? null;
            if (is_string($value)) {
                $out .= ' data-fs-' . $key . '="' . $value . '"';
            }
        }

        return isset($clean['parallax']) ? $out . ' data-fs-parallax' : $out;
    }

    /**
     * The runtime tags, once per request no matter how many nodes animate.
     *
     * @mago-ignore analysis:non-documented-property,mixed-method-access,mixed-assignment,mixed-operand
     */
    public static function assets(): string
    {
        if (!function_exists('request') || !function_exists('app')) {
            return '';
        }

        $request = request();

        if ($request->attributes->get(self::ASSETS_ATTRIBUTE) === true) {
            return '';
        }

        $request->attributes->set(self::ASSETS_ATTRIBUTE, true);

        $assets = app(\Flute\Core\Template\TemplateAssets::class);
        $out = '';

        foreach (self::ASSETS as $asset) {
            $out .= $assets->assetFunction($asset, false);
        }

        return $out;
    }

    /** @param list<string> $allowed */
    private static function pick(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
