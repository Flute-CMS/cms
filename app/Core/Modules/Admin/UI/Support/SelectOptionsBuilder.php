<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Support;

use Cycle\Database\Injection\Parameter;
use Cycle\ORM\Select;
use Cycle\ORM\Select\Repository;
use Flute\Admin\Packages\Search\SelectRegistry;
use Throwable;

/**
 * Resolves option lists for database-backed selects from the SelectRegistry; shared by RemoteSelect and the frozen Platform Select field.
 */
class SelectOptionsBuilder
{
    public function __construct(
        protected array $databaseConfig,
        protected ?string $filter = null,
        protected ?string $optionView = null,
        protected ?string $itemView = null,
        protected array $extraFields = [],
    ) {
    }

    /**
     * @param callable|null $filter custom filter callback applied to fetched items
     */
    public function databaseOptions(?callable $filter = null): array
    {
        $entity = $this->databaseConfig['entity'];
        if (!$entity) {
            return [];
        }

        $selectRegistry = app(SelectRegistry::class);
        $config = $selectRegistry->get($entity);

        if (!$config || !$selectRegistry->canUserAccessAlias($entity)) {
            return [];
        }

        $select = $this->scopedSelect($config);

        $orderBy = $this->databaseConfig['orderBy'] ?? null;
        if (is_string($orderBy) && $orderBy !== '') {
            $select->orderBy($orderBy);
        } elseif (is_array($orderBy)) {
            foreach ($orderBy as $column => $direction) {
                if (is_string($column) && $column !== '') {
                    $select->orderBy($column, strtoupper((string) $direction) === 'DESC' ? 'DESC' : 'ASC');
                }
            }
        }

        $limit = (int) ( $this->databaseConfig['limit'] ?? $config['limit'] ?? 0 );
        if ($limit > 0) {
            $select->limit($limit);
        }

        $items = $select->fetchAll();

        if ($filter) {
            $items = array_filter($items, $filter);
        }

        $optionView = $this->optionView ?? $config['optionView'] ?? null;
        $itemView = $this->itemView ?? $config['itemView'] ?? null;
        $extraFields = $this->extraFields;
        if (empty($extraFields) && !empty($config['extraFields'])) {
            $extraFields = $config['extraFields'];
        }

        $valueField = $this->databaseConfig['valueField'];
        $displayField = $this->databaseConfig['displayField'];

        $hasViews = $optionView || $itemView;
        $hasMeta = !empty($extraFields);

        $options = [];
        foreach ($items as $item) {
            if (!isset($item->{$valueField}, $item->{$displayField})) {
                continue;
            }

            $key = $item->{$valueField};
            $text = $item->{$displayField};

            if (!$hasViews && !$hasMeta) {
                $options[$key] = $text;

                continue;
            }

            $options[$key] = $this->buildMeta($item, $key, $text, $extraFields, $optionView, $itemView);
        }

        return $options;
    }

    /**
     * Returns null when the caller should leave existing options untouched
     * (no value, missing entity/config, or no resolvable ids); otherwise an
     * array (possibly empty) that should replace the current options.
     */
    public function preloadSelectedOptions(mixed $value): ?array
    {
        if (empty($value)) {
            return null;
        }

        $entity = $this->databaseConfig['entity'];
        if (!$entity) {
            return null;
        }

        $selectRegistry = app(SelectRegistry::class);
        $config = $selectRegistry->get($entity);
        if (!$config || !$selectRegistry->canUserAccessAlias($entity)) {
            return null;
        }

        $valueField = $this->databaseConfig['valueField'] ?? 'id';
        $displayField = $this->databaseConfig['displayField'] ?? 'name';

        $ids = is_array($value) ? $value : [$value];
        $ids = array_filter($ids, static fn($v) => $v !== '' && $v !== null);
        if (empty($ids)) {
            return null;
        }

        $keys = [];
        foreach ($ids as $id) {
            $key = is_object($id) ? $id->{$valueField} ?? null : $id;
            if (is_scalar($key) && $key !== '') {
                $keys[] = $key;
            }
        }

        $items = [];
        if ($keys !== []) {
            $found = [];
            $select = $this->scopedSelect($config)->where($valueField, 'IN', new Parameter($keys));
            foreach ($select->fetchAll() as $item) {
                $found[(string) $item->{$valueField}] = $item;
            }

            foreach ($keys as $key) {
                if (isset($found[(string) $key])) {
                    $items[] = $found[(string) $key];
                }
            }
        }

        $optionView = $this->optionView ?? $config['optionView'] ?? null;
        $itemView = $this->itemView ?? $config['itemView'] ?? null;
        $extraFields = $this->extraFields;
        if (empty($extraFields) && !empty($config['extraFields'])) {
            $extraFields = $config['extraFields'];
        }

        $options = [];
        foreach ($items as $item) {
            if (!isset($item->{$valueField}, $item->{$displayField})) {
                continue;
            }
            $key = $item->{$valueField};
            $text = $item->{$displayField};

            $options[$key] = $this->buildMeta($item, $key, $text, $extraFields, $optionView, $itemView);
        }

        return $options;
    }

    /**
     * The registry scope and the field's own conditions; the selected-value preload goes through it too,
     * so a preselected id outside the scope never renders.
     *
     * @param array<string, mixed> $config
     */
    protected function scopedSelect(array $config): Select
    {
        /** @var Repository $repository */
        $repository = orm()->getRepository($config['class']);
        $select = $repository->select();

        if (is_callable($config['scope'] ?? null)) {
            $config['scope']($select);
        }

        if (!empty($this->databaseConfig['conditions'])) {
            $select->where($this->databaseConfig['conditions']);
        }

        return $select;
    }

    /** A stored avatar path is relative to the site root, the option is drawn on any admin page. */
    public static function metaValue(string $field, mixed $value): mixed
    {
        return $field === 'avatar' && is_string($value) && $value !== '' ? url($value)->get() : $value;
    }

    protected function buildMeta(
        mixed $item,
        mixed $key,
        mixed $text,
        array $extraFields,
        ?string $optionView,
        ?string $itemView,
    ): array {
        $meta = ['text' => $text];

        foreach ($extraFields as $field) {
            if (isset($item->{$field})) {
                $meta[$field] = self::metaValue($field, $item->{$field});
            }
        }

        try {
            if ($optionView) {
                $meta['optionHtml'] = view($optionView, [
                    'item' => $item,
                    'text' => $text,
                    'value' => $key,
                ])->render();
            }
            if ($itemView) {
                $meta['itemHtml'] = view($itemView, [
                    'item' => $item,
                    'text' => $text,
                    'value' => $key,
                ])->render();
            }
        } catch (Throwable $e) {
            logs()->warning($e);
        }

        return $meta;
    }
}
