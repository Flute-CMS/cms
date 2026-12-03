<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Frame;

/**
 * The restylable parts of a theme's shell, declared under `layout` in theme.json.
 * Core never knows the parts: it only passes the theme's words to the AI, so a restyle lands on the right selector.
 */
final class LayoutMap
{
    private const MAX = 12;

    private const SELECTOR_MAX = 120;

    private const ABOUT_MAX = 320;

    /**
     * Fail-soft: an entry the core cannot read is dropped, the rest stay.
     *
     * @return array<string, array{selector: string, about: string}>
     *
     * @mago-ignore analysis:mixed-assignment
     */
    public static function parse(array $manifest): array
    {
        $parts = [];

        foreach (is_array($manifest['layout'] ?? null) ? $manifest['layout'] : [] as $name => $entry) {
            if (count($parts) >= self::MAX) {
                break;
            }

            if (!is_string($name) || preg_match('/^[a-z][a-z0-9-]{0,30}$/', $name) !== 1 || !is_array($entry)) {
                continue;
            }

            $selector = is_string($entry['selector'] ?? null) ? trim($entry['selector']) : '';

            // Text for the model, never a DOM query; still nothing that could end a rule or a tag.
            if (
                $selector === ''
                || strlen($selector) > self::SELECTOR_MAX
                || preg_match('/[{};<>]/', $selector) === 1
            ) {
                continue;
            }

            $about = FrameSchema::text($entry['about'] ?? null, '', 'en');
            $parts[$name] = ['selector' => $selector, 'about' => mb_substr(trim($about), 0, self::ABOUT_MAX)];
        }

        return $parts;
    }
}
