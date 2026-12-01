<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Services;

use Flute\Admin\Packages\Search\Contracts\AdminSearchResultInterface;

class AdminSearchResult implements AdminSearchResultInterface
{
    protected ?string $url = null;

    protected ?string $title = null;

    protected ?string $icon = '';

    protected ?string $category = '';

    protected int $relevance = 0;

    /** Client action id (flute:palette.action) — set instead of a URL for executable results. */
    protected ?string $action = null;

    /**
     * Stable group key (navigation, settings, actions, players, servers, invoices,
     * roles, modules…). Scoped prefixes ("@", ">", "/") filter on it; the
     * translated category stays the visible header.
     */
    protected string $group = '';

    protected string $subtitle = '';

    protected string $image = '';

    protected string $hint = '';

    /** Palette input to prefill instead of navigating ("@ " for "Give balance…"). */
    protected string $tip = '';

    /** Record id a quick action ("Give balance…" → pick a player) opens its surface with. */
    protected string $record = '';

    /** @var list<array{label: string, value: string}> preview pane rows */
    protected array $meta = [];

    public function __construct(
        ?string $title = null,
        ?string $url = null,
        ?string $icon = null,
        ?string $category = null,
        int $relevance = 0,
    ) {
        $this->title = $title;
        $this->url = $url;
        $this->icon = $icon;
        $this->category = $category;
        $this->relevance = $relevance;
    }

    public function getTitle(): string
    {
        return $this->title ?? '';
    }

    public function getUrl(): string
    {
        return $this->url ?? '';
    }

    public function getIcon(): string
    {
        return $this->icon ?? '';
    }

    public function getCategory(): string
    {
        return $this->category ?? '';
    }

    public function getRelevance(): int
    {
        return $this->relevance;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function setUrl(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function setIcon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function setCategory(string $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function setRelevance(int $relevance): self
    {
        $this->relevance = $relevance;

        return $this;
    }

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function setAction(?string $action): self
    {
        $this->action = $action;

        return $this;
    }

    public function getGroup(): string
    {
        return $this->group;
    }

    public function setGroup(string $group): self
    {
        $this->group = $group;

        return $this;
    }

    public function getSubtitle(): string
    {
        return $this->subtitle;
    }

    public function setSubtitle(string $subtitle): self
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    public function getImage(): string
    {
        return $this->image;
    }

    public function setImage(string $image): self
    {
        $this->image = $image;

        return $this;
    }

    public function getHint(): string
    {
        return $this->hint;
    }

    public function setHint(string $hint): self
    {
        $this->hint = $hint;

        return $this;
    }

    public function getTip(): string
    {
        return $this->tip;
    }

    public function setTip(string $tip): self
    {
        $this->tip = $tip;

        return $this;
    }

    public function getRecord(): string
    {
        return $this->record;
    }

    public function setRecord(string $record): self
    {
        $this->record = $record;

        return $this;
    }

    /** @return list<array{label: string, value: string}> */
    public function getMeta(): array
    {
        return $this->meta;
    }

    /** @param list<array{label: string, value: string}> $meta */
    public function setMeta(array $meta): self
    {
        $this->meta = $meta;

        return $this;
    }

    public function getHighlightedTitle(string $query): string
    {
        $title = $this->title ?? '';
        $cleanQuery = trim((string) preg_replace('/^(?:\/\w+\s*|[@>\/#]\s*)/u', '', $query));

        // Matched on the raw title and escaped piece by piece, so a query never lands inside an entity.
        $parts = $cleanQuery === ''
            ? false
            : preg_split('/(' . preg_quote($cleanQuery, '/') . ')/iu', $title, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return e($title);
        }

        $html = '';
        foreach ($parts as $i => $part) {
            $html .= ( $i % 2 ) === 1 ? '<mark class="search-highlight">' . e($part) . '</mark>' : e($part);
        }

        return $html;
    }

    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'url' => $this->url,
            'icon' => $this->icon,
            'category' => $this->category,
            'relevance' => $this->relevance,
            'action' => $this->action,
            'group' => $this->group,
            'subtitle' => $this->subtitle,
            'image' => $this->image,
            'hint' => $this->hint,
            'tip' => $this->tip,
            'record' => $this->record,
            'meta' => $this->meta,
        ];
    }
}
