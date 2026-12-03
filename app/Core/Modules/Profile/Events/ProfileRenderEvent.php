<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Events;

use Flute\Core\Database\Entities\User;

class ProfileRenderEvent
{
    public const NAME = 'flute.profile.render';

    protected ?User $user;

    protected string $activeTab;

    protected array $tabs = [];

    protected string $type;

    public function __construct(?User $user, string $activeTab, string $type = 'full')
    {
        $this->user = $user;
        $this->activeTab = $activeTab;
        $this->type = $type;
    }

    public function getActiveTab(): ?string
    {
        return $this->activeTab;
    }

    public function setUser(User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getType(): string
    {
        return $this->type;
    }
}
