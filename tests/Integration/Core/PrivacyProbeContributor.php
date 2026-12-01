<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Closure;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\PersonalDataContributor;
use RuntimeException;

final class PrivacyProbeContributor implements PersonalDataContributor
{
    public int $erased = 0;

    public ?int $lastUserId = null;

    /** @param array<string, mixed>|null $export null = export() throws */
    public function __construct(
        private readonly string $key,
        private readonly ?array $export,
        public ?Closure $onErase = null,
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function export(User $user): array
    {
        if ($this->export === null) {
            throw new RuntimeException('module down');
        }

        return $this->export + ['for' => $user->id];
    }

    public function erase(User $user): void
    {
        $this->erased++;
        $this->lastUserId = $user->id;

        if ($this->onErase !== null) {
            ( $this->onErase )($user);
        }
    }
}
