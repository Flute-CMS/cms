<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Core\Modules\Auth\Services\Support\AuthValidator;
use Flute\Core\Services\ConfigurationService;
use Nette\Schema\ValidationException;
use PHPUnit\Framework\TestCase;

final class AuthValidatorTest extends TestCase
{
    private function makeValidator(bool $asText = false): AuthValidator
    {
        $limits = [
            'auth.validation.login.min_length' => 3,
            'auth.validation.login.max_length' => 32,
            'auth.validation.name.min_length' => 2,
            'auth.validation.name.max_length' => 64,
            'auth.validation.password.min_length' => 6,
            'auth.validation.password.max_length' => 128,
        ];
        $config = $this->createStub(ConfigurationService::class);
        $config
            ->method('get')
            ->willReturnCallback(static function (string $key) use ($limits, $asText) {
                $limit = $limits[$key] ?? null;

                return $asText && $limit !== null ? (string) $limit : $limit;
            });

        return new AuthValidator($config);
    }

    public function testValidateRegistrationReturnsNormalizedObject(): void
    {
        $result = $this->makeValidator()->validateRegistration([
            'email' => 'user@example.com',
            'login' => 'johndoe',
            'name' => 'John',
            'password' => 'secret123',
            'remember_me' => true,
        ]);

        $this->assertSame('user@example.com', $result->email);
        $this->assertSame('johndoe', $result->login);
        $this->assertSame('John', $result->name);
        $this->assertSame('secret123', $result->password);
        $this->assertTrue($result->remember_me);
    }

    public function testValidateRegistrationRejectsShortPassword(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeValidator()->validateRegistration([
            'email' => 'user@example.com',
            'login' => 'johndoe',
            'name' => 'John',
            'password' => 'x',
            'remember_me' => true,
        ]);
    }

    public function testValidateRegistrationRejectsInvalidEmail(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeValidator()->validateRegistration([
            'email' => 'not-an-email',
            'login' => 'johndoe',
            'name' => 'John',
            'password' => 'secret123',
            'remember_me' => true,
        ]);
    }

    public function testValidateAuthRequiresLoginAndPassword(): void
    {
        $result = $this->makeValidator()->validateAuth([
            'login' => 'johndoe',
            'password' => 'secret123',
            'remember_me' => false,
        ]);

        $this->assertSame('johndoe', $result->login);
        $this->assertSame('secret123', $result->password);
        $this->assertFalse($result->remember_me);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function lengths(): iterable
    {
        yield 'login at the minimum' => ['login', 'abc', true];
        yield 'login under the minimum' => ['login', 'ab', false];
        yield 'login at the maximum' => ['login', str_repeat('a', 32), true];
        yield 'login over the maximum' => ['login', str_repeat('a', 33), false];
        yield 'name at the minimum' => ['name', 'Jo', true];
        yield 'name under the minimum' => ['name', 'J', false];
        yield 'name at the maximum' => ['name', str_repeat('n', 64), true];
        yield 'name over the maximum' => ['name', str_repeat('n', 65), false];
        yield 'password at the minimum' => ['password', 'sixsix', true];
        yield 'password under the minimum' => ['password', 'fivee', false];
        yield 'password at the maximum' => ['password', str_repeat('p', 128), true];
        yield 'password over the maximum' => ['password', str_repeat('p', 129), false];
    }

    /** A limit saved from the settings form arrives as text. */
    #[\PHPUnit\Framework\Attributes\DataProvider('lengths')]
    public function testRegistrationLengthsHoldAtTheirLimitsWhenTheConfigHoldsText(
        string $field,
        string $value,
        bool $accepted,
    ): void {
        $data = [
            'email' => 'user@example.com',
            'login' => 'johndoe',
            'name' => 'John',
            'password' => 'secret123',
            'remember_me' => true,
        ];
        $data[$field] = $value;

        if (!$accepted) {
            $this->expectException(ValidationException::class);
        }

        $this->assertSame($value, $this->makeValidator(asText: true)->validateRegistration($data)->{$field});
    }

    public function testValidateAuthRejectsMissingLogin(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeValidator()->validateAuth([
            'password' => 'secret123',
            'remember_me' => false,
        ]);
    }

    public function testValidateAuthRejectsMissingPassword(): void
    {
        $this->expectException(ValidationException::class);

        $this->makeValidator()->validateAuth([
            'login' => 'johndoe',
            'remember_me' => false,
        ]);
    }
}
