<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire\Concerns;

use Flute\Admin\UI\PageContext;

/** Wire input is untyped: a surface takes it only through these. */
trait ReadsInput
{
    /** @return list<string> */
    private static function list(PageContext $context, string $key): array
    {
        $value = $context->input($key, []); // @mago-expect analysis:mixed-assignment — request input is untyped

        $out = [];

        // @mago-expect analysis:mixed-assignment — request input is untyped
        foreach (is_array($value) ? $value : [] as $item) {
            if (is_string($item) || is_int($item)) {
                $out[] = (string) $item;
            }
        }

        return $out;
    }

    private static function int(PageContext $context, string $key): int
    {
        $value = $context->input($key, 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($value) ? (int) $value : 0;
    }

    private static function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? (string) $value : '';
    }
}
