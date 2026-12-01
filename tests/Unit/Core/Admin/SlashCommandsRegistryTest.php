<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Search\Services\SlashCommandsRegistry;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class SlashCommandsRegistryTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SlashCommandsRegistry::clear();
    }

    protected function tearDown(): void
    {
        SlashCommandsRegistry::clear();

        parent::tearDown();
    }

    public function test_register_normalizes_leading_slash_and_overwrites_same_command(): void
    {
        SlashCommandsRegistry::register('user', 'Users', 'user.svg');
        SlashCommandsRegistry::register('/user', 'Updated users', 'users.svg');

        self::assertSame(
            [
                [
                    'command' => '/user',
                    'description' => 'Updated users',
                    'icon' => 'users.svg',
                ],
            ],
            SlashCommandsRegistry::all(),
        );
        self::assertSame('Updated users', SlashCommandsRegistry::get('/user')['description']);
        self::assertSame('Updated users', SlashCommandsRegistry::get('user')['description']);
    }

    public function test_register_rejects_empty_command(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Slash command name cannot be empty.');

        SlashCommandsRegistry::register(' / ', 'Broken');
    }
}
