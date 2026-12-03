<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use BackedEnum;
use Flute\Admin\Packages\Search\SelectRegistry;
use Flute\Admin\Platform\Concerns\ComplexFieldConcern;
use Flute\Admin\Platform\Concerns\HasSelectBuilders;
use Flute\Admin\Platform\Concerns\HasSelectConfig;
use Flute\Admin\Platform\Concerns\Multipliable;
use Flute\Admin\Platform\Field;
use Flute\Admin\UI\Support\SelectOptionsBuilder;
use Illuminate\Support\Arr;

/**
 * Class Select.
 *
 * @method Select accesskey($value = true)
 * @method Select autofocus($value = true)
 * @method Select disabled($value = true)
 * @method Select form($value = true)
 * @method Select name(string $value = null)
 * @method Select required(bool $value = true)
 * @method Select size($value = true)
 * @method Select tabindex($value = true)
 * @method Select help(string $value = null)
 * @method Select popover(string $value = null)
 * @method Select options($value = null)
 * @method Select title(string $value = null)
 * @method Select maximumSelectionLength(int $value = 0)
 * @method Select allowAdd($value = true)
 */
class Select extends Field implements ComplexFieldConcern
{
    use Multipliable;
    use HasSelectConfig;
    use HasSelectBuilders;

    protected $view = 'admin::partials.fields.select';

    protected $attributes = [
        'class' => 'form-control',
        'data-select' => '',
        'yoyo' => false,
    ];

    protected $inlineAttributes = [
        'accesskey',
        'autofocus',
        'disabled',
        'form',
        'name',
        'required',
        'placeholder',
        'size',
        'tabindex',
        'multiple',
        'data-select',
        'data-mode',
        'data-search-url',
        'data-search-min-length',
        'data-search-delay',
        'data-search-fields',
        'data-entity',
        'data-display-field',
        'data-value-field',
        'data-max-items',
        'data-preload',
        'data-plugins',
        'data-allow-add',
        'data-searchable',
        'data-search-threshold',
        'data-extra-fields',
        'data-option-view',
        'data-item-view',
        'data-positioning',
    ];

    public function __construct()
    {
        $this->addBeforeRender(function () {
            $this->configureSelect();
        });
    }

    /**
     * @param class-string<\UnitEnum> $enum
     */
    public function fromEnum(string $enum, ?string $displayName = null): self
    {
        $options = [];
        foreach ($enum::cases() as $item) {
            $key = $item instanceof BackedEnum ? $item->value : $item->name;
            $options[$key] = is_null($displayName) ? __($item->name) : $item->$displayName();
        }
        $this->set('options', $options);

        return $this->addBeforeRender(function () use ($enum) {
            $current = $this->get('value');
            $value = [];
            foreach (is_iterable($current) ? $current : Arr::wrap($current) as $item) {
                if ($item instanceof $enum) {
                    $value[] = $item instanceof BackedEnum ? $item->value : $item->name;
                } else {
                    $value[] = $item;
                }
            }
            $this->set('value', $value);
        });
    }

    public function empty(string $name = '', string $key = ''): self
    {
        return $this->addBeforeRender(function () use ($name, $key) {
            $options = $this->get('options', []);

            if (!is_array($options)) {
                $options = $options->toArray();
            }

            $value = [$key => $name] + $options;

            $this->set('options', $value);
            $this->set('allowEmpty', '1');
        });
    }

    /**
     * @return $this
     */
    public function taggable()
    {
        $this->set('tags', true);

        return $this;
    }

    /** @return $this */
    public function yoyo()
    {
        $this->set('yoyo', true);

        return $this;
    }

    public function options(array $options): self
    {
        return $this->set('options', $options)->setConfig('mode', 'static');
    }

    public function fromDatabase(
        string $entity,
        string $displayField,
        ?string $valueField = 'id',
        ?array $searchFields = null,
        ?array $conditions = null,
    ): self {
        return $this->setDatabaseConfigs([
            'entity' => $entity,
            'displayField' => $displayField,
            'valueField' => $valueField,
            'searchFields' => $searchFields,
            'conditions' => $conditions,
        ])->setConfig('mode', 'database');
    }

    public function searchable(bool $searchable = true, ?int $minLength = 2, ?int $delay = 300): self
    {
        return $this->setConfigs([
            'searchable' => $searchable,
            'minSearchLength' => $minLength,
            'searchDelay' => $delay,
            'mode' => 'async',
            'uiSearch' => true,
        ]);
    }

    /**
     * - null: auto (enabled when options > threshold, or for non-static modes)
     * - true: always
     * - false: never
     */
    public function uiSearch(?bool $enabled = null, int $threshold = 6): self
    {
        return $this->setConfigs([
            'uiSearch' => $enabled,
            'searchThreshold' => $threshold,
        ]);
    }

    public function multiple(bool $multiple = true): self
    {
        return $this->setConfigs([
            'multiple' => $multiple,
            'maxItems' => $multiple ? 100 : 1,
            'removeButton' => $multiple,
        ]);
    }

    public function single(): self
    {
        return $this->multiple(false);
    }

    protected function configureSelect(): void
    {
        // Auto-promote database → async for lazy entities (must run before other config)
        if ($this->getConfig('mode') === 'database') {
            $entity = $this->databaseConfig['entity'];
            if ($entity) {
                $selectRegistry = app(SelectRegistry::class);
                $registryConfig = $selectRegistry->get($entity);
                if (!empty($registryConfig['lazy'])) {
                    $this->setConfig('mode', 'async');
                    $this->setConfig('preload', true);
                    $this->setConfig('uiSearch', true);
                    $this->setConfig('minSearchLength', 0);
                }
            }
        }

        $this->set('multiple', $this->getConfig('multiple'))->set(
            'maxItems',
            $this->getConfig('multiple') ? $this->getConfig('maxItems', 100) : 1,
        )->set('mode', $this->getConfig('mode'))->set('data-positioning', $this->getConfig('positioning', 'dropdown'));

        $this->set('data-allow-add', $this->getConfig('allowAdd') ? 'true' : 'false');

        if ($this->get('allowEmpty') || $this->getConfig('allowEmpty')) {
            $this->set('allowEmpty', true);
        }

        $uiSearch = $this->getConfig('uiSearch', null);
        $this->set('data-searchable', $uiSearch === null ? 'auto' : ( $uiSearch ? 'true' : 'false' ));
        $this->set('data-search-threshold', (string) $this->getConfig('searchThreshold', 6));

        $plugins = $this->getConfig('plugins', []);
        if ($this->getConfig('clearButton')) {
            $plugins[] = 'clear_button';
        }
        if ($this->getConfig('multiple') && $this->getConfig('removeButton')) {
            $plugins[] = 'remove_button';
        }
        $this->set('data-plugins', json_encode(array_unique($plugins)));

        if ($this->getConfig('mode') === 'database') {
            $this->set('options', $this->optionsBuilder()->databaseOptions($this->getConfig('filter')));
        }

        if ($this->getConfig('mode') === 'async') {
            $this->configureAsyncMode();
        }

        if ($this->getConfig('mode') === 'async') {
            $options = $this->optionsBuilder()->preloadSelectedOptions($this->get('value'));
            if ($options !== null) {
                $this->set('options', $options);
            }
        }

        $this->configureRenderFunctions();

        $this->formatValue();
    }

    protected function configureAsyncMode(): void
    {
        $this
            ->set('data-search-url', '/admin/select/search')
            ->set('data-search-min-length', $this->getConfig('minSearchLength'))
            ->set('data-search-delay', $this->getConfig('searchDelay'))
            ->set('data-search-fields', json_encode($this->databaseConfig['searchFields']))
            ->set('data-entity', $this->databaseConfig['entity'])
            ->set('data-display-field', $this->databaseConfig['displayField'])
            ->set('data-value-field', $this->databaseConfig['valueField'])
            ->set('data-preload', $this->getConfig('preload') ? 'true' : 'false');

        $extraFields = $this->getConfig('extraFields', []);
        if (!empty($extraFields)) {
            $this->set('data-extra-fields', json_encode($extraFields));
        }

        if ($optionView = $this->getConfig('optionView')) {
            $this->set('data-option-view', $optionView);
        }
        if ($itemView = $this->getConfig('itemView')) {
            $this->set('data-item-view', $itemView);
        }
    }

    protected function optionsBuilder(): SelectOptionsBuilder
    {
        return new SelectOptionsBuilder(
            $this->databaseConfig,
            optionView: $this->getConfig('optionView'),
            itemView: $this->getConfig('itemView'),
            extraFields: $this->getConfig('extraFields', []),
        );
    }

    protected function configureRenderFunctions(): void
    {
        if ($renderOption = $this->getConfig('renderOption')) {
            $this->set('renderOption', $renderOption);
        }
        if ($renderItem = $this->getConfig('renderItem')) {
            $this->set('renderItem', $renderItem);
        }
        if ($renderNoResults = $this->getConfig('renderNoResults')) {
            $this->set('renderNoResults', $renderNoResults);
        }
    }

    protected function formatValue(): void
    {
        $value = $this->get('value');
        if (is_iterable($value)) {
            $valueField = $this->databaseConfig['valueField'];
            $values = [];
            foreach ($value as $item) {
                $values[] = is_object($item) ? $item->{$valueField} : $item;
            }
            $this->set('value', $values);
        } elseif (is_object($value)) {
            $valueField = $this->databaseConfig['valueField'];
            $this->set('value', $value->{$valueField});
        }
    }
}
