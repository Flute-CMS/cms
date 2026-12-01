<?php

declare(strict_types = 1);

namespace Flute\Core\Players;

use Flute\Core\Database\Entities\User;

final class Actor
{
    private function __construct(
        private readonly ?User $user,
    ) {
    }

    public static function fromUser(?User $user): self
    {
        return new self($user);
    }

    public static function guest(): self
    {
        return new self(null);
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function id(): ?int
    {
        return $this->user?->id;
    }

    public function isGuest(): bool
    {
        return $this->user === null;
    }

    public function can(string $permission): bool
    {
        if ($permission === '') {
            return true;
        }

        if ($this->user === null) {
            return false;
        }

        // The session user goes through the permission service (superuser and implies-expansion); the raw lookup knows neither.
        if (function_exists('user')) {
            try {
                $service = user();
                $current = $service->getCurrentUser();
                if ($current !== null && $current->id === $this->user->id) {
                    return (bool) $service->can($permission);
                }
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — falls through to the entity lookup below.
            }
        }

        return $this->user->hasPermission($permission);
    }
}
