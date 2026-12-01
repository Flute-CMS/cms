<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api;

use Flute\Core\Api\Http\Controllers\Concerns\HandlesApiAuth;
use Nette\Schema\Message;
use Nette\Schema\ValidationException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class AuthValidationErrorsTest extends TestCase
{
    public function test_errors_are_keyed_by_field_path(): void
    {
        $errors = $this->messages(new ValidationException(null, [
            new Message('Bad email.', Message::PatternMismatch, ['email']),
            new Message('Too short.', Message::LengthOutOfRange, ['password']),
            new Message('Also bad.', Message::PatternMismatch, ['email']),
        ]));

        self::assertSame(['email' => ['Bad email.', 'Also bad.'], 'password' => ['Too short.']], $errors);
    }

    public function test_root_errors_land_under_payload(): void
    {
        self::assertSame(
            ['payload' => ['Unexpected item.']],
            $this->messages(new ValidationException(null, [new Message(
                'Unexpected item.',
                Message::UnexpectedItem,
                [],
            )])),
        );
        self::assertSame(['payload' => ['Broken.']], $this->messages(new ValidationException('Broken.')));
    }

    /** @return array<string, list<string>> */
    private function messages(ValidationException $e): array
    {
        $host = new class {
            use HandlesApiAuth;
        };

        return ( new ReflectionMethod($host, 'validationMessages') )->invoke($host, $e);
    }
}
