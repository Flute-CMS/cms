<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields;

use Flute\Admin\Platform\Field;

class Tab extends Field
{
    public function title(string $title): self
    {
        $this->set('title', $title);

        return $this;
    }

    public function badge(mixed $badge): self
    {
        $this->set('badge', $badge);

        return $this;
    }

    public function icon(string $icon): self
    {
        $this->set('icon', $icon);

        return $this;
    }

    public function active(bool $active = true): self
    {
        $this->set('active', $active);

        return $this;
    }

    public function layouts(array $layouts): self
    {
        $this->set('layouts', $layouts);

        return $this;
    }

    public function slug(?string $slug): self
    {
        $this->set('slug', $slug);

        return $this;
    }

    public function href(string $href): self
    {
        $this->set('href', $href);

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->get('title');
    }

    /** @return mixed */
    public function getBadge()
    {
        return $this->get('badge');
    }

    public function getIcon(): ?string
    {
        return $this->get('icon');
    }

    public function getName(): ?string
    {
        return $this->get('name');
    }

    public function isActive(): bool
    {
        return $this->get('active', false);
    }

    public function getLayouts(): array
    {
        return $this->get('layouts', []);
    }

    /** @return string|null */
    public function getSlug()
    {
        return $this->get('slug');
    }

    public function getHref(): ?string
    {
        return $this->get('href');
    }
}
