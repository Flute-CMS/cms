<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Table;

use Flute\Admin\UI\Schema\Component;

/**
 * A toolbar filter for a {@see Table}; its `key` must be in the table's filter allow-list or TableState drops the value.
 */
final class Filter extends Component
{
    private const TYPES = ['select', 'text', 'bool'];

    public function __construct(string $key, string $label)
    {
        parent::__construct('table-filter', $key);

        $this->prop('key', $key);
        $this->prop('label', $label);
        $this->prop('control', 'select');
    }

    /**
     * Signature-compatible with {@see Component::make()}: the first arg is the filter key, also the component id.
     */
    public static function make(string $key, ?string $label = null): static
    {
        return new static($key, $label ?? $key);
    }

    public function key(): string
    {
        return (string) $this->getProp('key', $this->getId());
    }

    /**
     * The toolbar always renders the empty choice from {@see emptyLabel()}; options must not carry their own `''` entry, or it prints twice.
     * @param array<int|string, string> $options value => already-translated label
     */
    public static function choices(string $key, string $label, array $options, ?string $allLabel = null): static
    {
        return static::make($key, $label)
            ->options($options)
            ->emptyLabel($allLabel ?? 'admin.filters.status.all');
    }

    /**
     * Yes/no filter. Values stay `yes` / `no`, which is what every query layer in
     * the admin already reads.
     */
    public static function yesNo(string $key, string $label, ?string $yesLabel = null, ?string $noLabel = null): static
    {
        return self::choices($key, $label, [
            'yes' => (string) __($yesLabel ?? 'def.yes'),
            'no' => (string) __($noLabel ?? 'def.no'),
        ]);
    }

    /**
     * Active/inactive filter whose values are `yes`/`no` (what boolean-backed
     * queries read).
     */
    public static function activity(string $key, string $label): static
    {
        return self::choices($key, $label, [
            'yes' => (string) __('admin.filters.status.active'),
            'no' => (string) __('admin.filters.status.inactive'),
        ]);
    }

    /**
     * Active/inactive filter whose values are the words `active`/`inactive` —
     * the shape status-string tables (themes, gateways, servers, modules) use.
     *
     * @param array<string, string> $extra additional value => label pairs
     */
    public static function statuses(string $key, string $label, array $extra = []): static
    {
        return self::choices($key, $label, [
            'active' => (string) __('admin.filters.status.active'),
            'inactive' => (string) __('admin.filters.status.inactive'),
        ] + $extra);
    }

    /**
     * Rolling-window filter. Keys are the window ids the queries expect
     * (`7d`, `30d`, …); labels come from the shared `admin.filters.periods.*`.
     *
     * @param list<string> $windows
     */
    public static function period(string $key, array $windows = ['7d', '30d', '90d'], ?string $label = null): static
    {
        $options = [];
        foreach ($windows as $window) {
            $options[$window] = (string) __('admin.filters.periods.' . $window);
        }

        return self::choices(
            $key,
            $label ?? (string) __('admin.filters.period'),
            $options,
            'admin.filters.periods.all',
        );
    }

    /**
     * @param array<int|string, string> $options
     */
    public function options(array $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * Label for the "no value" option. Defaults to `def.all`; override when the
     * empty value is a meaningful default rather than "everything" (e.g. the
     * default sort order).
     */
    public function emptyLabel(string $label): static
    {
        return $this->prop('emptyLabel', $label);
    }

    /**
     * Searchable, lazily-loaded options from a {@see \Flute\Admin\Packages\Search\SelectRegistry}
     * alias (`users`, `servers`, `roles`, …) instead of a fixed list: the toolbar
     * control fetches matches as you type and renders them with the alias' option
     * view (avatar for a user, `ip:port · mod` for a server).
     *
     * @param array{optionView?: string, itemView?: string, extraFields?: list<string>, minLength?: int, delay?: int} $options
     */
    public function remote(string $alias, array $options = []): static
    {
        $this->prop('remoteOptions', $options);

        return $this->prop('remote', $alias);
    }

    public function remoteAlias(): ?string
    {
        $alias = $this->getProp('remote');

        return is_string($alias) && $alias !== '' ? $alias : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function remoteOptions(): array
    {
        return (array) $this->getProp('remoteOptions', []);
    }

    /**
     * Control kind: select|text|bool. Unknown values fall back to `select`.
     */
    public function type(string $type): static
    {
        return $this->prop('control', in_array($type, self::TYPES, true) ? $type : 'select');
    }

    public function controlType(): string
    {
        return (string) $this->getProp('control', 'select');
    }
}
