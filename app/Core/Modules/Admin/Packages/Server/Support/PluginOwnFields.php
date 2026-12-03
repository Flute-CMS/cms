<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\PageContext;

/**
 * Fields a plugin adds to its connection beyond the credentials: the custom table and its declared options.
 *
 * @phpstan-import-type Plugin from IntegrationCatalog
 */
final class PluginOwnFields
{
    /**
     * @param Plugin $plugin
     * @param array<string, mixed> $stored
     * @return list<Input|Select>
     */
    public static function fields(array $plugin, array $stored): array
    {
        return [
            ...(
                $plugin['extras'] === 'lr_table'
                    ? [Input::make('table_name', __('admin-server.plugins.connect.table'))
                        ->placeholder('lvl_base')
                        ->value((string) ( $stored['table_name'] ?? '' ))]
                    : []
            ),
            ...array_map(
                static fn(string $name, string|array $option): Input|Select => is_array($option)
                    ? Select::make('option_' . $name, __($option['label']))
                        ->options(array_map(__(...), $option['choices']))
                        ->value((string) ( $stored[$name] ?? array_key_first($option['choices']) ))
                    : Input::make('option_' . $name, __($option))->value((string) ( $stored[$name] ?? '' )),
                array_keys($plugin['options']),
                $plugin['options'],
            ),
        ];
    }

    /**
     * Valid submitted values to merge over the saved connection; an empty table falls back to the stored one.
     *
     * @param Plugin $plugin
     * @param array<string, mixed> $stored
     * @return array<string, string>
     */
    public static function values(PageContext $ctx, array $plugin, array $stored): array
    {
        $out = [];
        $table = trim((string) $ctx->input('table_name', $stored['table_name'] ?? ''));
        if ($table !== '' && preg_match('/^\w{1,64}$/', $table)) {
            $out['table_name'] = $table;
        }
        foreach ($plugin['options'] as $name => $option) {
            $value = mb_substr(trim((string) $ctx->input('option_' . $name, '')), 0, 128);
            if ($value !== '' && ( !is_array($option) || isset($option['choices'][$value]) )) {
                $out = [$name => $value] + $out;
            }
        }

        return $out;
    }
}
