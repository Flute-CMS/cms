<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Ai\Capabilities\Attributes\Capability;
use Flute\Core\Ai\Capabilities\Attributes\Method;
use Flute\Core\Database\Entities\User;

/** A capability for the API action route test: one read, one write, one write that needs approval. */
#[Capability('zzapi', summary: 'Test capability for the API action route')]
final class ApiActionCapability
{
    /** @var list<string> */
    public static array $written = [];

    #[Method(permission: 'admin.zzapi.view', summary: 'echo(text) — returns the text')]
    public function echo(string $text): array
    {
        return ['text' => $text];
    }

    #[Method(permission: 'admin.zzapi', summary: 'note(text) — records the text', writes: User::class)]
    public function note(string $text): array
    {
        self::$written[] = $text;

        return ['noted' => $text];
    }

    #[Method(permission: 'admin.zzapi', summary: 'wipe() — forgets every note', writes: User::class, approve: true)]
    public function wipe(): array
    {
        self::$written = [];

        return ['wiped' => true];
    }
}
