<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Search\Contracts;

interface SearchResultInterface
{
    /**
     * @return int|string|null
     */
    public function getId();

    public function getTitle(): string;

    public function getUrl(): string;

    public function getDescription(): ?string;

    public function getImage(): ?string;

    public function getType(): string;

    public function setId(int|string|null $id): self;

    public function setTitle(string $title): self;

    public function setUrl(string $url): self;

    public function setDescription(string $description): self;

    public function setImage(string $image): self;

    public function setType(string $type): self;
}
