<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

use Flute\Admin\UI\Schema\Component;

/**
 * A per-row action for a {@see Table}: a display and identity descriptor; execution goes through the existing ActionRegistry/Executor.
 */
final class RowAction extends Component
{
    /** @var null|callable(array<string,mixed>):bool */
    private $visibility = null;

    /** @var null|callable(array<string,mixed>):?string */
    private $confirmation = null;

    public function __construct(string $name, ?string $label = null)
    {
        parent::__construct('table-row-action', $name);

        $this->prop('name', $name);
        $this->prop('label', $label ?? $name);
    }

    /**
     * Signature-compatible with {@see Component::make()}: the first arg is the action name, also the component id.
     */
    public static function make(string $name, ?string $label = null): static
    {
        return new static($name, $label);
    }

    /**
     * Asks Flute AI about the row: posts nothing, the click hands {kind, id, label} to the assistant panel. Hidden without `admin.ai`.
     *
     * @param string $labelField row key whose value names the record in the chip
     */
    public static function askAi(string $kind, string $labelField = 'name'): static
    {
        return (new static('askAi', 'admin.shell.ai.ask_about'))
            ->icon('flute.ai')
            ->prop('aiAsk', $kind)
            ->prop('aiLabelField', $labelField)
            ->visibleWhen(static function (): bool {
                try {
                    return ai()->assistant();
                } catch (\Throwable) {
                    return false;
                }
            });
    }

    /**
     * JSON for the `data-ai-ask` attribute of one row, or null for a regular action.
     *
     * @param array<string, mixed> $row
     */
    public function aiAskPayload(array $row): ?string
    {
        $kind = $this->getProp('aiAsk');
        if (!is_string($kind) || $kind === '') {
            return null;
        }

        $label = $row[(string) $this->getProp('aiLabelField', 'name')] ?? '';

        return (string) json_encode([
            'kind' => $kind,
            'id' => (string) ( $row['id'] ?? '' ),
            'label' => mb_substr(is_scalar($label) ? strip_tags((string) $label) : '', 0, 160),
        ], JSON_UNESCAPED_UNICODE);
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

    /**
     * Keep this action as a visible button next to the row's "…" menu. Reserved for
     * the one action a table is about; everything else lives in the menu.
     */
    public function inline(bool $inline = true): static
    {
        return $this->prop('inline', $inline);
    }

    public function isInline(): bool
    {
        return (bool) $this->getProp('inline', false);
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
     * A prompt that depends on the row; a null from it falls back to {@see confirmText()}.
     *
     * @param callable(array<string,mixed>):?string $text
     */
    public function confirmUsing(callable $text): static
    {
        $this->confirmation = $text;

        return $this->prop('confirm', true);
    }

    /**
     * @param array<string, mixed> $row
     */
    public function confirmFor(array $row): string
    {
        $text = $this->confirmation !== null ? ( $this->confirmation )($row) : null;

        return $text ?? (string) $this->getProp('confirmText', __('def.are_you_sure'));
    }

    /**
     * Shows this action only for rows the predicate accepts. Display only: the action's own ActionDescriptor still authorizes server-side.
     *
     * @param callable(array<string,mixed>):bool $predicate
     */
    public function visibleWhen(callable $predicate): static
    {
        $this->visibility = $predicate;

        return $this;
    }

    /**
     * @param array<string, mixed> $row
     */
    public function isVisibleFor(array $row): bool
    {
        return $this->visibility === null || (bool) ( $this->visibility )($row);
    }

    /**
     * Permission gate checked before showing/running this action. The action's
     * own ActionDescriptor still authorizes server-side; this is the UI hint.
     *
     * @param string|array<int, string> $permission
     */
    public function permission(string|array $permission): static
    {
        return $this->prop('permission', $permission);
    }
}
