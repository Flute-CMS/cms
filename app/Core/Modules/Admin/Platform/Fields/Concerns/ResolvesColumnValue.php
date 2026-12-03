<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields\Concerns;

use Flute\Admin\Platform\Repository;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Value-resolution helpers for a table column; reads the host class's $name property.
 */
trait ResolvesColumnValue
{
    protected function sluggable(): string
    {
        return Str::slug($this->name);
    }

    protected function resolveSourceValue(mixed $source): mixed
    {
        if ($source instanceof Repository) {
            return $source->getContent($this->name);
        }

        if (is_array($source)) {
            return Arr::get($source, $this->name);
        }

        $value = $source;
        foreach (explode('.', $this->name) as $segment) {
            if (is_array($value)) {
                if (!array_key_exists($segment, $value)) {
                    return null;
                }

                $value = $value[$segment];

                continue;
            }

            if (is_object($value)) {
                if (!isset($value->{$segment}) && !property_exists($value, $segment)) {
                    return null;
                }

                $value = $value->{$segment};

                continue;
            }

            return null;
        }

        return $value;
    }
}
