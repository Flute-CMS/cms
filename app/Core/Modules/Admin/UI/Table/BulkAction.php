<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

use Flute\Admin\UI\Schema\Component;

/**
 * A bulk action for a {@see Table}: runs on the selected row ids through the existing ActionRegistry/Executor.
 * Permission model: a bulk handler receives the selected ids and is expected to
 * authorize EACH id individually (a coarse table-level permission hint may be
 * set via {@see permission()} for showing the action, but per-id authorization
 * is the handler's responsibility).
 */
final class BulkAction extends Component
{
    public function __construct(string $name, ?string $label = null)
    {
        parent::__construct('table-bulk-action', $name);

        $this->prop('name', $name);
        $this->prop('label', $label ?? $name);
    }

    /**
     * Signature-compatible with {@see Component::make()}: the first arg is the
     * registered action name (also the component id), second the label.
     */
    public static function make(string $name, ?string $label = null): static
    {
        return new static($name, $label);
    }

    public function name(): string
    {
        return (string) $this->getProp('name', $this->getId());
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    public function icon(string $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /**
     * Visual intent token (e.g. primary|danger|muted). Interpreted by renderer.
     */
    public function color(string $color): static
    {
        return $this->prop('color', $color);
    }

    public function requiresConfirmation(bool $confirm = true): static
    {
        return $this->prop('confirm', $confirm);
    }

    public function needsConfirmation(): bool
    {
        return (bool) $this->getProp('confirm', false);
    }

    /**
     * Confirmation prompt text. Setting it implies confirmation is required.
     */
    public function confirmText(string $text): static
    {
        $this->prop('confirm', true);

        return $this->prop('confirmText', $text);
    }

    /**
     * Coarse table-level hint for showing the action; the handler still authorizes each selected id.
     *
     * @param string|array<int, string> $permission
     */
    public function permission(string|array $permission): static
    {
        return $this->prop('permission', $permission);
    }
}
