<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;

final class TestProfileTab extends ProfileTab
{
    public function __construct(
        private readonly string $id,
        private readonly string $path,
        private readonly string $title,
        private readonly int $order,
        private readonly ?string $icon = null,
        private readonly bool $fullWidth = false,
        private readonly string $content = '',
        private readonly bool $canView = true,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getContent(User $user): string
    {
        return $this->content;
    }

    public function getOrder(): int
    {
        return $this->order;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function canView(User $user): bool
    {
        return $this->canView;
    }

    public function isFullWidth(): bool
    {
        return $this->fullWidth;
    }
}
