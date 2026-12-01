<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;

/**
 * Permission grid, one row per resource; submits `scope_state[<resource>]` and works without JS.
 */
final class ScopeMatrix extends Field
{
    public function fieldType(): string
    {
        return 'field-scope-matrix';
    }

    /**
     * @param list<array{key: string, title: string, items: list<array{resource: string, title: string, can_write: bool}>}> $groups
     */
    public function groups(array $groups): static
    {
        return $this->prop('groups', $groups);
    }

    /**
     * @param array<string, string> $state resource => 'none'|'read'|'write'
     */
    public function state(array $state): static
    {
        return $this->prop('state', $state);
    }
}
