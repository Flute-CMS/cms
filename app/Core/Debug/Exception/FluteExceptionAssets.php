<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

use Flute\Core\Http\CspNonce;

/**
 * Inlines the stylesheet and script from Resources/ so the page survives a broken asset pipeline.
 */
final class FluteExceptionAssets
{
    public function css(): string
    {
        return (
            '<link rel="stylesheet" href="/assets/fonts/geist/geist.css">'
            . '<style>'
            . self::read('exception.css')
            . '</style>'
        );
    }

    /**
     * @param array<string, mixed> $boot
     */
    public function js(array $boot): string
    {
        $json = json_encode(
            $boot,
            JSON_THROW_ON_ERROR
            | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES,
        );

        // Inlined into the script itself: the HTMX overlay loader re-creates script
        // nodes and drops their attributes, so a separate JSON payload node is lost.
        return (
            '<script'
            . CspNonce::attribute()
            . '>'
            . str_replace('__FX_BOOT__', $json, self::read('exception.js'))
            . '</script>'
        );
    }

    private static function read(string $name): string
    {
        $file = __DIR__ . '/Resources/' . $name;
        $contents = is_file($file) ? file_get_contents($file) : false;

        return $contents === false ? '' : $contents;
    }
}
