<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

/**
 * Storage for the Select field's default and database configuration arrays.
 */
trait HasSelectConfig
{
    protected array $config = [
        'mode' => 'static', // static|database|async
        'multiple' => false, // multiple selection mode
        'maxItems' => 1, // maximum number of items that can be selected
        'uiSearch' => null, // null=auto, true=always, false=never (UI only)
        'searchThreshold' => 6, // auto-enable UI search when options > threshold (static mode)
        'searchable' => false, // enable search (async mode helper)
        'minSearchLength' => 2, // minimum search query length
        'searchDelay' => 300, // search delay in milliseconds
        'preload' => false, // preload options in async mode
        'clearButton' => true, // show clear button
        'removeButton' => false, // show remove button
        'allowEmpty' => false, // allow empty option
        'allowAdd' => false, // allow adding new options
        'positioning' => 'dropdown', // dropdown|aligned
        'plugins' => [], // default plugins (UI search plugin is enabled dynamically)
        'renderOption' => null, // custom option render function
        'renderItem' => null, // custom item render function
        'renderNoResults' => null, // custom no results render function
        'filter' => null, // custom filter function
        'extraFields' => [], // extra entity fields to include as option metadata
        'optionView' => null, // Blade view name for option rendering
        'itemView' => null, // Blade view name for item rendering
    ];

    protected array $databaseConfig = [
        'entity' => null, // entity alias
        'displayField' => null, // display field name
        'valueField' => 'id', // value field name
        'searchFields' => [], // fields to search in
        'conditions' => [], // additional query conditions
        'orderBy' => null, // order by field and direction
        'limit' => 20, // query limit
    ];

    public function setConfig(string $key, mixed $value): self
    {
        $this->config[$key] = $value;

        return $this;
    }

    public function setConfigs(array $configs): self
    {
        foreach ($configs as $key => $value) {
            $this->setConfig($key, $value);
        }

        return $this;
    }

    /** @return mixed */
    public function getConfig(string $key, mixed $default = null)
    {
        return $this->config[$key] ?? $default;
    }

    public function setDatabaseConfig(string $key, mixed $value): self
    {
        $this->databaseConfig[$key] = $value;

        return $this;
    }

    public function setDatabaseConfigs(array $configs): self
    {
        foreach ($configs as $key => $value) {
            $this->setDatabaseConfig($key, $value);
        }

        return $this;
    }
}
