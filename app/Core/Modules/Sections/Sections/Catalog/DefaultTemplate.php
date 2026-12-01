<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Storage\PublicFiles;

/**
 * Default logic-less markup of a catalog block: `Resources/templates/<key, . → ->.html`
 * plus the model helpers its templates share (header, image URL, focus point).
 */
trait DefaultTemplate
{
    abstract public static function key(): string;

    public static function template(): ?string
    {
        $file = dirname(__DIR__, 2) . '/Resources/templates/' . str_replace('.', '-', static::key()) . '.html';

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    /** Attributes the default templates use that the markup cleaner keeps only when the block allows them. */
    public static function contract(): BlockContract
    {
        return self::defaultContract();
    }

    /** The same, for a block that adds its own hooks to it. */
    protected static function defaultContract(): BlockContract
    {
        return new BlockContract(optional: [
            'data-fs-slot',
            'data-fs-ratio',
            'data-fs-fit',
            'data-fs-style',
            'data-fs-scroller',
            'data-fs-track',
            'data-fs-arrows',
            'data-fs-scroll',
        ]);
    }

    /** What `sections::partials.head` prints, as template values (`has_head` = any of the three is set). */
    protected static function headModel(array $settings): array
    {
        $head = [];

        foreach (['eyebrow', 'title', 'subtitle'] as $key) {
            $head[$key] = trim(is_scalar($settings[$key] ?? null) ? (string) $settings[$key] : '');
        }

        return $head + ['has_head' => implode('', $head) !== ''];
    }

    protected static function imageUrl(mixed $path): string
    {
        $path = is_string($path) ? trim($path) : '';

        if ($path === '') {
            return '';
        }

        // A local file that is gone draws a broken-image frame where the Blade background showed nothing.
        $local = preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//~i', $path) !== 1;

        $missing =
            $local
            && !is_file(public_path((string) parse_url($path, PHP_URL_PATH)))
            && PublicFiles::address($path) === null;

        return $missing ? '' : asset($path);
    }

    /**
     * A template has no `style`: the focus point ("30% 70%") becomes `fs-fx-30 fs-fy-70`,
     * snapped to 10% steps, which the stylesheet maps to object-position.
     */
    protected static function focusClass(mixed $path): string
    {
        $path = is_string($path) ? trim($path) : '';

        return self::snapFocus($path === '' ? '' : media_focus($path));
    }

    protected static function snapFocus(string $focus): string
    {
        if (preg_match('/^(\d+(?:\.\d+)?)% (\d+(?:\.\d+)?)%$/', $focus, $m) !== 1) {
            return '';
        }

        $snap = static fn(string $v): int => (int) ( round(min(100.0, (float) $v) / 10) * 10 );

        return 'fs-fx-' . $snap($m[1]) . ' fs-fy-' . $snap($m[2]);
    }
}
