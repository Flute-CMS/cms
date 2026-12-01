<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile {
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\CoreModules\Profile\Fixtures\ExposedUserExistsMiddleware;
    use PHPUnit\Framework\Attributes\DataProvider;

    final class UserExistsMiddlewareInputTest extends FluteTestCase
    {
        #[DataProvider('profileIdentifiers')]
        public function test_profile_identifier_normalization_rejects_bad_request_values(
            mixed $input,
            int|string|null $expected,
        ): void {
            $middleware = new ExposedUserExistsMiddleware();

            self::assertSame($expected, $middleware->identifier($input));
        }

        public static function profileIdentifiers(): array
        {
            return [
                'positive int id' => [42, 42],
                'numeric string id' => [' 0042 ', 42],
                'uri string' => ['tester', 'tester'],
                'zero id' => ['0', null],
                'negative int' => [-1, null],
                'blank string' => ['   ', null],
                'array input' => [['id' => 1], null],
                'null input' => [null, null],
            ];
        }
    }
}
