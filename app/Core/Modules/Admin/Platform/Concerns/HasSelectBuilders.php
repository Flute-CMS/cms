<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

/**
 * Fluent builders for Select, writing into the config storage of HasSelectConfig.
 */
trait HasSelectBuilders
{
    public function positioning(string $mode): self
    {
        return $this->setConfig('positioning', $mode);
    }

    /**
     * Shorthand for aligned positioning mode
     */
    public function aligned(): self
    {
        return $this->positioning('aligned');
    }

    public function orderBy(string $field, string $direction = 'ASC'): self
    {
        return $this->setDatabaseConfig('orderBy', "{$field} {$direction}");
    }

    public function limit(int $limit): self
    {
        return $this->setDatabaseConfig('limit', $limit);
    }

    public function clearButton(bool $enabled = true): self
    {
        return $this->setConfig('clearButton', $enabled);
    }

    public function removeButton(bool $enabled = true): self
    {
        return $this->setConfig('removeButton', $enabled);
    }

    public function preload(bool $enabled = true): self
    {
        return $this->setConfig('preload', $enabled);
    }

    public function setRenders(?string $option = null, ?string $item = null, ?string $noResults = null): self
    {
        return $this->setConfigs([
            'renderOption' => $option,
            'renderItem' => $item,
            'renderNoResults' => $noResults,
        ]);
    }

    /**
     * View receives: $item, $text, $value.
     * Example: ->optionView('admin::partials.select.role-option')
     */
    public function optionView(string $bladeView): self
    {
        return $this->setConfig('optionView', $bladeView);
    }

    /**
     * View receives: $item, $text, $value.
     * Example: ->itemView('admin::partials.select.role-item')
     */
    public function itemView(string $bladeView): self
    {
        return $this->setConfig('itemView', $bladeView);
    }

    /**
     * Extra entity fields exposed as option metadata (data-data JSON) for custom renderers.
     *
     * @param array $fields e.g. ['avatar', 'color', 'icon', 'email']
     */
    public function withMeta(array $fields): self
    {
        return $this->setConfig('extraFields', $fields);
    }

    public function maxItems(int $max): self
    {
        return $this->setConfig('maxItems', $max);
    }

    public function addPlugin(string $plugin): self
    {
        $plugins = $this->getConfig('plugins', []);
        $plugins[] = $plugin;

        return $this->setConfig('plugins', array_unique($plugins));
    }

    public function removePlugin(string $plugin): self
    {
        $plugins = $this->getConfig('plugins', []);

        return $this->setConfig('plugins', array_diff($plugins, [$plugin]));
    }

    public function filter(callable $callback): self
    {
        return $this->setConfig('filter', $callback);
    }

    public function allowAdd(bool $allow = true): self
    {
        return $this->setConfig('allowAdd', $allow);
    }
}
