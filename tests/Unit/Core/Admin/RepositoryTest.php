<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Repository;
use Flute\Tests\Support\FluteTestCase;

final class RepositoryTest extends FluteTestCase
{
    public function test_repository_reads_nested_content_with_dot_notation_and_defaults(): void
    {
        $repository = new Repository([
            'user' => [
                'profile' => [
                    'name' => 'Alice',
                    'flags' => [
                        'enabled' => false,
                    ],
                ],
            ],
            'page' => '0',
        ]);

        self::assertSame('Alice', $repository->getContent('user.profile.name'));
        self::assertFalse($repository->getContent('user.profile.flags.enabled'));
        self::assertSame('0', $repository->getContent('page'));
        self::assertSame('fallback', $repository->getContent('user.profile.email', 'fallback'));
    }

    public function test_repository_set_is_chainable_and_uses_underlying_dot_notation(): void
    {
        $repository = new Repository();

        self::assertSame($repository, $repository->set('user.name', 'Alice'));
        self::assertSame('Alice', $repository->getContent('user.name'));
        self::assertSame(['user' => ['name' => 'Alice']], $repository->toArray());
    }

    public function test_repository_count_and_empty_state_follow_current_items(): void
    {
        $repository = new Repository();

        self::assertTrue($repository->isEmpty());

        $repository->set('id', 0);

        self::assertFalse($repository->isEmpty());
        self::assertSame(1, $repository->count());
    }
}
