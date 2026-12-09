<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

use Flute\Admin\UI\Schema\Component;

/**
 * A column of a {@see Table}: maps a row key to a header and formats its cell value,
 * by a plain string cast or a caller-supplied render callable `fn($value, $row): string` — when a render
 * callable is set the produced HTML is considered trusted by the renderer (it is
 * emitted via `{!! !!}`), so callers MUST escape any untrusted data themselves.
 */
final class Column extends Component
{
    /** @var null|callable(mixed,array<string,mixed>):string */
    private $renderer = null;

    public function __construct(string $key, ?string $label = null)
    {
        parent::__construct('table-column', $key);

        $this->prop('key', $key);
        $this->prop('label', $label ?? $key);
    }

    /**
     * Signature-compatible with {@see Component::make()}: the first arg is the row key, also the component id.
     */
    public static function make(string $key, ?string $label = null): static
    {
        return new static($key, $label);
    }

    public function key(): string
    {
        return (string) $this->getProp('key', $this->getId());
    }

    public function sortable(bool $sortable = true): static
    {
        return $this->prop('sortable', $sortable);
    }

    public function isSortable(): bool
    {
        return (bool) $this->getProp('sortable', false);
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    /**
     * Cell text alignment (left|center|right). Interpreted by the renderer.
     */
    public function align(string $align): static
    {
        return $this->prop('align', $align);
    }

    /**
     * Fixed column width token (e.g. "120px", "20%"). Emitted as a style hint.
     */
    public function width(string $width): static
    {
        return $this->prop('width', $width);
    }

    /** Shown only in the wide layout: the default width holds the list's main columns, the record's page holds the rest. */
    public function extra(bool $extra = true): static
    {
        return $this->prop('extra', $extra);
    }

    /** A translation key shown as a tooltip by the header: what the column's numbers mean. */
    public function hint(string $hint): static
    {
        return $this->prop('hint', $hint);
    }

    public function badge(bool $badge = true): static
    {
        return $this->prop('badge', $badge);
    }

    public function copyable(bool $copyable = true): static
    {
        return $this->prop('copyable', $copyable);
    }

    /**
     * Preferred rich-cell API: render the cell through a Blade view, so markup stays auto-escaped.
     * Receives $value, $row, $column and $data.
     *
     * @param array<string, mixed> $data extra view data (e.g. labels)
     */
    public function view(string $view, array $data = []): static
    {
        $this->prop('cellView', $view);

        return $this->prop('cellViewData', $data);
    }

    /**
     * A tiny lazy sparkline per row from a chart source; visible rows load in one batched request. $params maps a row to its params.
     *
     * @param callable(array<string,mixed>):array<string,mixed> $params
     * @param string $period 24h|7d|30d|90d
     * @param string $mode line|bars
     */
    public function spark(string $source, callable $params, string $period = '24h', string $mode = 'line'): static
    {
        $this->sparkParams = $params;
        $this->prop('align', $this->getProp('align', 'right'));

        return $this->view('admin::partials.cell-spark', ['source' => $source, 'period' => $period, 'mode' => $mode]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function sparkParams(array $row): array
    {
        return $this->sparkParams !== null ? (array) ( $this->sparkParams )($row) : [];
    }

    /** @var null|callable(array<string,mixed>):array<string,mixed> */
    private $sparkParams = null;

    public function cellView(): ?string
    {
        $v = $this->getProp('cellView');

        return is_string($v) && $v !== '' ? $v : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function cellViewData(): array
    {
        $d = $this->getProp('cellViewData', []);

        return is_array($d) ? $d : [];
    }

    /**
     * Low-level per-cell formatter (legacy escape hatch): returned HTML is trusted and bypasses Blade escaping; prefer {@see view()}.
     *
     * @param callable(mixed,array<string,mixed>):string $fn
     */
    public function render(callable $fn): static
    {
        $this->renderer = $fn;
        $this->prop('hasRenderer', true);

        return $this;
    }

    public function hasRenderer(): bool
    {
        return $this->renderer !== null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public function value(array $row): mixed
    {
        return $row[$this->key()] ?? null;
    }

    /**
     * Produce the display string for a cell: a render callable wins, otherwise
     * the value is cast to string (null/bool normalized for display).
     *
     * @param array<string, mixed> $row
     */
    public function format(mixed $value, array $row): string
    {
        if ($this->renderer !== null) {
            return (string) ( $this->renderer )($value, $row);
        }

        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            return implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $value));
        }

        return (string) $value;
    }
}
