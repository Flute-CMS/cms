<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\OwnerSetup;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class OwnerSetupTest extends FluteTestCase
{
    #[DataProvider('emails')]
    public function test_a_sign_in_name_is_made_from_the_email(string $email, string $login): void
    {
        self::assertSame($login, OwnerSetup::loginFrom($email));
        self::assertMatchesRegularExpression('/^[a-zA-Z0-9._-]{6,20}$/', $login);
    }

    /** @return array<string, array{string, string}> */
    public static function emails(): array
    {
        return [
            'long enough' => ['ivan.petrov@example.com', 'ivan.petrov'],
            'short borrows the domain' => ['me@arena.gg', 'me_arena'],
            'plus tag is dropped' => ['owner+site@arena.gg', 'ownersite'],
            'short on both sides' => ['a@b.io', 'a_b_owner'],
            'non-latin' => ['иван@пример.рф', 'site_owner'],
            'too long' => ['a.very.long.mailbox.name.indeed@example.com', 'a.very.long.mailbox.'],
        ];
    }

    public function test_the_display_name_is_readable(): void
    {
        self::assertSame('Ivan Petrov', OwnerSetup::nameFrom('ivan.petrov@example.com', 'ivan.petrov'));
        self::assertSame('me_arena', OwnerSetup::nameFrom('me@arena.gg', 'me_arena'));
    }
}
