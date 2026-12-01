<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use Flute\Core\Validator\FluteValidator;
use Flute\Core\Validator\Rules\RulesDb;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class RulesDbTest extends FluteTestCase
{
    #[DataProvider('validSqlIdentifiers')]
    public function test_db_rules_accept_safe_table_and_column_identifiers(string $identifier): void
    {
        RulesDbProbe::assertValidIdentifier($identifier);

        self::addToAssertionCount(1);
    }

    #[DataProvider('invalidSqlIdentifiers')]
    public function test_db_rules_reject_unsafe_table_and_column_identifiers(string $identifier): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid SQL identifier');

        RulesDbProbe::assertValidIdentifier($identifier);
    }

    public function test_unique_rejects_unsafe_table_before_querying_database(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid SQL identifier: 'users;DROP'");

        RulesDbProbe::unique(
            new NoFlashValidator(),
            ['email' => 'a@example.com'],
            'email',
            'unique',
            [
                'users;DROP',
                'email',
            ],
        );
    }

    public function test_exists_requires_table_and_column_parameters(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("The 'exists' rule needs a table and a column");

        RulesDbProbe::exists(new NoFlashValidator(), ['role_id' => 1], 'role_id', 'exists', ['roles']);
    }

    public function test_exists_rejects_unsafe_column_before_querying_database(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid SQL identifier: 'id where 1=1'");

        RulesDbProbe::exists(
            new NoFlashValidator(),
            ['role_id' => 1],
            'role_id',
            'exists',
            [
                'roles',
                'id where 1=1',
            ],
        );
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function validSqlIdentifiers(): iterable
    {
        yield 'table' => ['users'];
        yield 'snake case' => ['user_roles'];
        yield 'schema table' => ['public.users'];
        yield 'column' => ['steam_id_64'];
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function invalidSqlIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'starts with digit' => ['1users'];
        yield 'semicolon' => ['users;DROP'];
        yield 'space' => ['users where 1=1'];
        yield 'dash' => ['user-roles'];
        yield 'quoted' => ['`users`'];
    }
}

final class RulesDbProbe
{
    use RulesDb {
        validateIdentifier as public;
    }

    public static function assertValidIdentifier(string $identifier): void
    {
        self::validateIdentifier($identifier);
    }
}

final class NoFlashValidator extends FluteValidator
{
    public function flashErrors(): void
    {
    }
}
