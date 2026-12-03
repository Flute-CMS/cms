<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnCreate;
use Cycle\ORM\Entity\Behavior\Hook;
use Cycle\ORM\Entity\Behavior\Listener\Hook as HookListener;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;

final class EntityHookTest extends FluteTestCase
{
    private static int $calls = 0;

    public static function heard(): void
    {
        self::$calls++;
    }

    public function test_a_hook_into_a_class_that_cannot_load_compiles_and_is_skipped(): void
    {
        $target = ['Absent\\Services\\Catalog', 'changed'];
        $schema = [];
        (new Hook($target, OnCreate::class))
            ->withRole('row')
            ->modifySchema($schema);
        self::assertNotSame([], $schema);

        $event = ( new ReflectionClass(OnCreate::class) )->newInstanceWithoutConstructor();
        ( new HookListener($target, [OnCreate::class]) )($event);

        self::$calls = 0;
        ( new HookListener([self::class, 'heard'], [OnCreate::class]) )($event);
        self::assertSame(1, self::$calls);
    }
}
