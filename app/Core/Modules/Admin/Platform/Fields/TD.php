<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\Platform\Fields\Concerns\HasColumnAttributes;
use Flute\Admin\Platform\Fields\Concerns\HasColumnLayout;
use Flute\Admin\Platform\Fields\Concerns\ResolvesColumnValue;
use Flute\Admin\Platform\Repository;
use Illuminate\Contracts\View\Factory;
use Illuminate\View\View;

class TD extends Cell
{
    use HasColumnLayout;
    use HasColumnAttributes;
    use ResolvesColumnValue;

    public const ALIGN_LEFT = 'start';

    public const ALIGN_CENTER = 'center';

    public const ALIGN_RIGHT = 'end';

    /**
     * @var bool
     */
    protected $sort = false;

    /**
     * @var bool
     */
    protected $allowUserHidden = true;

    /**
     * @var bool
     */
    protected $defaultHidden = false;

    /**
     * @var bool
     */
    protected $defaultSort = false;

    /**
     * @var string
     */
    protected $defaultSortDirection = 'asc';

    /**
     * @var bool
     */
    protected $searchable = true;

    /**
     * @var bool
     */
    protected $isSelection = false;

    public function sort(bool $sort = true): self
    {
        $this->sort = $sort;

        return $this;
    }

    public function buildTh(): Factory|View
    {
        if ($this->isSelection) {
            $tableId = $this->getAttribute('tableId', 'default');

            return view('admin::partials.layouts.th-selection', [
                'tableId' => $tableId,
                'aria_hidden' => $this->hasAttribute('hidden') ? 'true' : null,
            ]);
        }

        $style = $this->style;
        $width = is_numeric($this->width) ? $this->width . 'px' : $this->width;
        $minWidth = is_numeric($this->minWidth) ? $this->minWidth . 'px' : $this->minWidth;

        if ($this->hasAttribute('hidden')) {
            $style = ( $style ? $style . '; ' : '' ) . 'display: none;';
        }

        $tableId = $this->getAttribute('tableId', 'default');

        return view('admin::partials.layouts.th', [
            'width' => $width,
            'minWidth' => $minWidth,
            'align' => $this->align,
            'sort' => $this->sort,
            'sortUrl' => $this->buildSortUrl(),
            'column' => $this->column,
            'title' => $this->title,
            'slug' => $this->sluggable(),
            'style' => $style,
            'data_column' => $this->sluggable(),
            'aria_hidden' => $this->hasAttribute('hidden') ? 'true' : null,
            'tableId' => $tableId,
            'defaultSort' => $this->defaultSort,
            'defaultSortDirection' => $this->defaultSortDirection,
        ]);
    }

    public function buildTd(mixed $source, ?object $loop = null): Factory|View
    {
        $value = null;
        $style = $this->style;

        if ($this->hasAttribute('hidden')) {
            $style = ( $style ? $style . '; ' : '' ) . 'display: none;';
        }

        if ($source instanceof Repository) {
            $value = $this->render ? $this->handler($source, $loop) : $source->getContent($this->name);
        } else {
            $value = $this->render ? $this->handler($source, $loop) : $this->resolveSourceValue($source);
        }

        if ($this->isSelection) {
            return view('admin::partials.layouts.td-selection', [
                'value' => $value,
                'aria_hidden' => $this->hasAttribute('hidden') ? 'true' : null,
                'tableId' => $this->getAttribute('tableId', 'default'),
            ]);
        }

        return view('admin::partials.layouts.td', [
            'align' => $this->align,
            'value' => $value,
            'render' => $this->render,
            'slug' => $this->sluggable(),
            'width' => is_numeric($this->width) ? $this->width . 'px' : $this->width,
            'style' => $style,
            'class' => $this->class,
            'colspan' => $this->colspan,
            'data_column' => $this->sluggable(),
            'aria_hidden' => $this->hasAttribute('hidden') ? 'true' : null,
        ]);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isAllowUserHidden(): bool
    {
        return $this->allowUserHidden;
    }

    public function buildItemMenu(): Factory|View|null
    {
        if (!$this->isAllowUserHidden()) {
            return null;
        }

        return view('admin::partials.layouts.selectedTd', [
            'title' => $this->title,
            'slug' => $this->sluggable(),
            'defaultHidden' => var_export($this->defaultHidden, true),
        ]);
    }

    public function cantHide(bool $hidden = false): self
    {
        $this->allowUserHidden = $hidden;

        return $this;
    }

    public function defaultHidden(bool $hidden = true): self
    {
        $this->defaultHidden = $hidden;

        return $this;
    }

    public function buildSortUrl(): string
    {
        $currentSort = request()->input('sort', '');
        $newSort = $currentSort === $this->column ? '-' . $this->column : $this->column;

        $query = array_merge(request()->input(), ['sort' => $newSort]);

        return url()->withGet()->addParams($query)->get();
    }

    public function disableSearch(bool $disable = true): self
    {
        $this->searchable = !$disable;

        return $this;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    public static function isShowVisibleColumns(array $columns): bool
    {
        return collect($columns)->filter(static fn($column) => $column->isAllowUserHidden())->isNotEmpty();
    }

    public function asSelection(bool $selection = true): self
    {
        $this->isSelection = $selection;
        $this->disableSearch();
        $this->cantHide();

        return $this;
    }

    public static function selection(string $name = 'id'): self
    {
        return static::make($name)->asSelection();
    }

    public function isSelectionColumn(): bool
    {
        return $this->isSelection;
    }

    /**
     * @param string $tableId The table identifier
     */
    public function isHiddenByUserPreference(string $tableId): bool
    {
        if (!$this->isAllowUserHidden()) {
            return false;
        }

        $cookieKey = "columns_{$tableId}";
        $cookieValue = cookie()->get($cookieKey) ?? null;

        if (!$cookieValue) {
            return $this->defaultHidden;
        }

        $preferences = is_string($cookieValue) ? json_decode($cookieValue, true) : null;
        $columnSlug = $this->sluggable();

        if (is_array($preferences) && isset($preferences[$columnSlug])) {
            return !$preferences[$columnSlug];
        }

        return $this->defaultHidden;
    }

    public function defaultSort(bool $defaultSort = true, string $defaultSortDirection = 'asc'): self
    {
        if ($defaultSort) {
            $this->sort = true;
        }

        $this->defaultSort = $defaultSort;
        $this->defaultSortDirection = $defaultSortDirection;

        $this->setAttribute('defaultSort', $defaultSort);
        $this->setAttribute('defaultSortDirection', $defaultSortDirection);

        return $this;
    }
}
