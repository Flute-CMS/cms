<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

final class Select extends Field
{
    public function fieldType(): string
    {
        return 'field-select';
    }

    /**
     * @param array<int|string, string> $options value => label map
     */
    public function options(array $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * Options under headings, as heading => option values; the rest follow under "No group".
     *
     * @param array<string, list<int|string>> $groups
     */
    public function groups(array $groups): static
    {
        return $this->prop('groups', $groups);
    }

    /**
     * @param array<int|string, array<string, mixed>> $meta value => metadata map
     */
    public function optionsMeta(array $meta): static
    {
        return $this->prop('optionsMeta', $meta);
    }

    /**
     * Options from a SelectRegistry alias (searched over /admin/select/search); falls back to options() without its permission.
     *
     * @param array{optionView?: string, itemView?: string, extraFields?: list<string>, minLength?: int, delay?: int} $options
     */
    public function remote(string $alias, array $options = []): static
    {
        $this->prop('remoteOptions', $options);

        return $this->prop('remote', $alias);
    }

    public function multiple(bool $multiple = true): static
    {
        return $this->prop('multiple', $multiple);
    }

    /**
     * Search box visibility for the native admin select dropdown.
     * 'auto' (default) shows it past a threshold; true/false force it.
     */
    public function searchable(string|bool $mode = true): static
    {
        return $this->prop('searchable', is_bool($mode) ? ( $mode ? 'true' : 'false' ) : $mode);
    }

    public function allowEmpty(bool $allow = true): static
    {
        return $this->prop('allowEmpty', $allow);
    }
}
