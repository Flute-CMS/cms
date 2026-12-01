<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Contracts;

interface AdminSearchResultInterface
{
    public function getTitle(): string;

    public function getUrl(): string;

    public function setTitle(string $title): self;

    public function setUrl(string $url): self;
}
