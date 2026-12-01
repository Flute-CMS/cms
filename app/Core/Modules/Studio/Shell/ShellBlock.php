<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Shell;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Renderer\ShellPlacement;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/**
 * A piece of the site frame. Its values are per visitor, so they are read on every render, never through the data cache.
 */
abstract class ShellBlock extends Section
{
    /** `logo` → key `shell.logo`, view `studio::shell.logo`, template `templates/logo.html` */
    abstract protected static function name(): string;

    abstract protected static function icon(): string;

    /** @return array<Field> the block's own settings */
    protected static function settings(): array
    {
        return [];
    }

    protected static function region(): string
    {
        return 'start';
    }

    /**
     * Dropdown placements as worded options.
     *
     * @param list<string> $values
     * @return array<string, string>
     */
    protected static function placements(array $values): array
    {
        return array_combine($values, array_map(
            static fn(string $value): string => 'studio-shell.placements.' . $value,
            $values,
        ));
    }

    /**
     * What the block shows that is kept outside Studio, for its inspector: what is there now and where it changes.
     *
     * @return array{note: string, lines: list<string>, edit?: array{url: string, label: string}}|null
     */
    public static function about(string $slot = ''): ?array
    {
        return null;
    }

    /**
     * @param list<string> $lines
     * @return array{note: string, lines: list<string>, edit?: array{url: string, label: string}}
     */
    protected static function kept(string $note, array $lines, string $url, string $permission, string $label): array
    {
        $out = [
            'note' => __($note),
            'lines' => array_values(array_filter($lines, static fn(string $line): bool => $line !== '')),
        ];

        if (function_exists('user') && user()->can($permission)) {
            $out['edit'] = ['url' => (string) url($url), 'label' => __($label)];
        }

        return $out;
    }

    final public static function key(): string
    {
        return 'shell.' . static::name();
    }

    final public static function meta(): SectionMeta
    {
        return new SectionMeta(
            'studio-shell.blocks.' . static::name() . '.label',
            static::icon(),
            SectionMeta::SHELL,
            DataPolicy::none(),
        );
    }

    final public static function fields(): array
    {
        $regions = [];

        foreach (ShellPlacement::REGIONS as $region) {
            $regions[$region] = 'studio-shell.regions.' . $region;
        }

        return [
            ...static::settings(),
            Field::select('region')->options($regions)->default(static::region())->label('studio-shell.fields.region'),
            Field::text('show')->max(80)->literal()->label('studio-shell.fields.show'),
        ];
    }

    final public static function axes(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'studio::shell.' . static::name();
    }

    public static function variantLabel(string $variant): string
    {
        return 'studio-shell.blocks.' . static::name() . '.variants.' . $variant;
    }

    public static function template(): ?string
    {
        $file = __DIR__ . '/templates/' . static::name() . '.html';

        return is_file($file) ? (string) file_get_contents($file) : null;
    }
}
