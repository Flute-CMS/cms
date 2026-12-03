<?php

use Flute\Core\Seo\JsonLd;
use Illuminate\Support\HtmlString;

if (!function_exists('json_ld')) {
    /**
     * Safe to print with `{{ }}`.
     *
     * @param array<string, mixed> $data
     */
    function json_ld(array $data): HtmlString
    {
        return new HtmlString(JsonLd::script($data));
    }
}
