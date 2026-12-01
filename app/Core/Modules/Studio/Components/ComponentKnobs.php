<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Support\RichTextSanitizer;
use Flute\Core\Modules\Studio\Skin\Contrast;

/**
 * Settings that are not words in the markup become CSS variables, `data-*` attributes, a row limit or raw markup; only declared slots apply.
 */
final class ComponentKnobs
{
    /**
     * Attributes of the block's box (` style="--overlay:#000" data-align="center"`).
     *
     * @param array<array-key, mixed> $settings
     * @param list<string> $declared
     */
    public static function attributes(array $settings, array $declared): string
    {
        $style = '';
        $out = '';

        foreach (ComponentSection::VARIABLES as $slot => [$variable, $unit]) {
            $value = is_scalar($settings[$slot] ?? null) ? (string) $settings[$slot] : '';

            if (!in_array($slot, $declared, true) || preg_match('/^(?:#[0-9a-f]{3,6}|\d{1,4})$/i', $value) !== 1) {
                continue;
            }

            $style .= $variable . ':' . ( $unit === '%' ? (string) ( (int) $value / 100 ) : $value . $unit ) . ';';

            if ($slot === 'overlay') {
                // words over the scrim stay readable whatever tint the owner picks
                $style .= '--overlay-ink:' . Contrast::inkOn($value) . ';';
            }
        }

        foreach (ComponentSection::VARIANTS as $slot) {
            $value = is_string($settings[$slot] ?? null) ? $settings[$slot] : '';

            if (in_array($slot, $declared, true) && preg_match('/^[a-z][a-z0-9-]{0,23}$/', $value) === 1) {
                $out .= ' data-' . $slot . '="' . $value . '"';
            }
        }

        return ( $style === '' ? '' : ' style="' . $style . '"' ) . $out;
    }

    /**
     * The row limit laid over the binding and the static rows.
     *
     * @param array<array-key, mixed> $settings
     * @return array<array-key, mixed>
     */
    public static function limited(array $settings): array
    {
        $limit = is_numeric($settings['limit'] ?? null) ? (int) $settings['limit'] : 0;

        if ($limit < 1) {
            return $settings;
        }

        if (is_string($settings['source'] ?? null) && trim($settings['source']) !== '') {
            $settings['source'] =
                trim((string) preg_replace('/(?:^|\s)limit=\S*/', '', $settings['source'])) . ' limit=' . $limit;
        }

        if (is_array($settings['items'] ?? null)) {
            $settings['items'] = array_slice($settings['items'], 0, $limit);
        }

        return $settings;
    }

    /**
     * `{{&body}}`: the rich text, sanitized again on the way out.
     *
     * @param array<array-key, mixed> $settings
     * @return array<string, string>
     */
    public static function parts(array $settings): array
    {
        $body = is_string($settings['body'] ?? null) ? trim($settings['body']) : '';

        return $body === '' ? [] : ['body' => RichTextSanitizer::sanitize($body)];
    }
}
