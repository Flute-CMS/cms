<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Fields\TD;
use Flute\Admin\Platform\Repository;
use Flute\Tests\Support\FluteTestCase;

final class TDValueResolutionTest extends FluteTestCase
{
    public function test_td_resolves_nested_array_repository_and_object_values(): void
    {
        $column = TestableTD::make('user.profile.name');
        $object = (object) [
            'user' => (object) [
                'profile' => [
                    'name' => 'Ada',
                ],
            ],
        ];

        self::assertSame('Ada', $column->valueFrom([
            'user' => [
                'profile' => [
                    'name' => 'Ada',
                ],
            ],
        ]));
        self::assertSame('Ada', $column->valueFrom(new Repository([
            'user' => [
                'profile' => [
                    'name' => 'Ada',
                ],
            ],
        ])));
        self::assertSame('Ada', $column->valueFrom($object));
    }

    public function test_td_returns_null_for_missing_nested_value(): void
    {
        self::assertNull(TestableTD::make('user.profile.name')->valueFrom([
            'user' => [],
        ]));
    }
}

final class TestableTD extends TD
{
    public function valueFrom(mixed $source): mixed
    {
        return $this->resolveSourceValue($source);
    }
}
