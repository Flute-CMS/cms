<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Search\Handlers;

use Flute\Core\Modules\Search\Contracts\SearchResultInterface;

class SearchResult implements SearchResultInterface
{
    protected int|string|null $id = null;

    protected string $title = '';

    protected string $url = '';

    protected ?string $description = null;

    protected ?string $image = null;

    protected string $type = '';

    protected array $extraParams = [];

    /**
     * @param array $extraParams extra result parameters
     */
    public function __construct(
        ?string $title = null,
        ?string $url = null,
        ?string $image = null,
        ?string $description = null,
        ?string $type = null,
        array $extraParams = [],
    ) {
        $this->title = $title ?? '';
        $this->url = $this->sanitizeUrl($url ?? '');
        $this->description = $description;
        $this->image = $image;
        $this->type = $type ?? '';
        $this->extraParams = $extraParams;
    }

    public function getId(): int|string|null
    {
        return $this->id;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setId(int|string|null $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function setUrl(string $url): self
    {
        $this->url = $this->sanitizeUrl($url);

        return $this;
    }

    public function setImage(string $image): self
    {
        $this->image = $image;

        return $this;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    /** @param mixed $value */
    public function setParam(string $key, $value): self
    {
        $this->extraParams[$key] = $value;

        return $this;
    }

    /** @return mixed|null */
    public function getParam(string $key)
    {
        return $this->extraParams[$key] ?? null;
    }

    public function removeParam(string $key): self
    {
        unset($this->extraParams[$key]);

        return $this;
    }

    public function getAllParams(): array
    {
        return $this->extraParams;
    }

    public function toArray(): array
    {
        return array_merge($this->extraParams, [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'description' => $this->description,
            'image' => $this->image,
            'type' => $this->type,
        ]);
    }

    private function sanitizeUrl(string $url): string
    {
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = trim(preg_replace('/[\x00-\x1F\x7F\xC2\xA0]/', '', $url) ?? '');
        if ($url === '') {
            return '';
        }

        if (str_starts_with($url, '//')) {
            return '';
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) === 1) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            return in_array($scheme, ['http', 'https'], true) ? $url : '';
        }

        return $url;
    }
}
