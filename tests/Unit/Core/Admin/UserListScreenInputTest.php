<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Admin\Fixtures\ExposedUserListScreen;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

final class UserListScreenInputTest extends FluteTestCase
{
    #[DataProvider('requestIds')]
    public function test_destructive_user_actions_reject_non_scalar_or_invalid_ids(mixed $input, ?int $expected): void
    {
        $screen = ( new ReflectionClass(ExposedUserListScreen::class) )->newInstanceWithoutConstructor();

        self::assertSame($expected, $screen->userId($input));
    }

    public static function requestIds(): array
    {
        return [
            'int id' => [7, 7],
            'numeric string id' => [' 007 ', 7],
            'zero' => ['0', null],
            'negative int' => [-1, null],
            'float string' => ['1.5', null],
            'alpha suffix' => ['12abc', null],
            'array payload' => [['999'], null],
            'object payload' => [(object) ['id' => 1], null],
        ];
    }
}
