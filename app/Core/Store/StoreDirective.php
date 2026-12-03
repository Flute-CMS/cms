<?php

declare(strict_types = 1);

namespace Flute\Core\Store;

/**
 * Backs the Blade `@store('name', $data)` directive: emits a JSON island the client folds into FluteStore.define('name', …).
 */
final class StoreDirective
{
    /**
     * @param array<string, mixed>|object $data
     */
    public function hydrate(string $name, array|object $data = []): string
    {
        // JSON_HEX_* closes the </script> breakout and quote/entity injection vectors.
        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT,
        );

        if ($json === false) {
            $json = '{}';
        }

        $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<script type="application/json" data-flute-store="' . $safeName . '">' . $json . '</script>';
    }
}
