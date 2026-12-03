<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\UserService;

use Flute\Core\Support\Device;

trait HandlesUserMagic
{
    public function device(): Device
    {
        if ($this->userDevice !== null) {
            return $this->userDevice;
        }

        return $this->userDevice = new Device();
    }

    public function getUserToken(): ?string
    {
        return $this->userToken;
    }

    public function __call(string $name, array $args): mixed
    {
        if (!$this->isLoggedIn() || $this->currentUser === null) {
            return false;
        }

        return $this->currentUser->$name(...$args);
    }

    public function __get(string $name): mixed
    {
        if (!$this->isLoggedIn()) {
            return null;
        }

        return $this->currentUser->$name ?? null;
    }
}
