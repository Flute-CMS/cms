<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Notifications\Contracts\DeliveryChannel;
use RuntimeException;

final class Q3bRecordingChannel implements DeliveryChannel
{
    /** @var list<array{int, string, string, ?string}> */
    public array $sent = [];

    public bool $reachable = true;

    public bool $fails = false;

    public int $attempts = 0;

    public function __construct(
        private readonly string $key = 'q3b_push',
    ) {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'q3b.channel';
    }

    public function available(User $user): bool
    {
        return $this->reachable;
    }

    public function send(User $user, string $title, string $body, ?string $url): void
    {
        $this->attempts++;
        if ($this->fails) {
            throw new RuntimeException('push gateway down');
        }

        $this->sent[] = [$user->id, $title, $body, $url];
    }
}
