<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Enums;

use Flute\Core\Enums\BootContext;
use PHPUnit\Framework\TestCase;

final class BootContextTest extends TestCase
{
    public function test_fromPath_admin_path_resolves_to_admin(): void
    {
        $context = BootContext::fromPath('/admin/users');

        self::assertSame(BootContext::Admin, $context);
    }

    public function test_fromPath_api_path_resolves_to_api(): void
    {
        $context = BootContext::fromPath('/api/v1/users');

        self::assertSame(BootContext::Api, $context);
    }

    public function test_fromPath_root_path_resolves_to_front(): void
    {
        $context = BootContext::fromPath('/');

        self::assertSame(BootContext::Front, $context);
    }

    public function test_fromPath_arbitrary_path_resolves_to_front(): void
    {
        $context = BootContext::fromPath('/store/checkout');

        self::assertSame(BootContext::Front, $context);
    }

    public function test_resolve_cli_flag_resolves_to_cli_ignoring_path(): void
    {
        $context = BootContext::resolve(true, '/admin/users');

        self::assertSame(BootContext::Cli, $context);
    }

    public function test_resolve_non_cli_admin_path_resolves_to_admin(): void
    {
        $context = BootContext::resolve(false, '/admin/dashboard');

        self::assertSame(BootContext::Admin, $context);
    }

    public function test_resolve_non_cli_null_path_resolves_to_front(): void
    {
        $context = BootContext::resolve(false, null);

        self::assertSame(BootContext::Front, $context);
    }

    public function test_shouldBoot_always_in_contexts_returns_true_for_any_context(): void
    {
        $result = BootContext::Front->shouldBoot(['always']);

        self::assertTrue($result);
    }

    public function test_shouldBoot_matching_context_value_returns_true(): void
    {
        $result = BootContext::Admin->shouldBoot(['admin', 'cli']);

        self::assertTrue($result);
    }

    public function test_shouldBoot_non_matching_context_returns_false(): void
    {
        $result = BootContext::Front->shouldBoot(['admin', 'cli']);

        self::assertFalse($result);
    }

    public function test_shouldBoot_empty_contexts_returns_false(): void
    {
        $result = BootContext::Front->shouldBoot([]);

        self::assertFalse($result);
    }

    public function test_shouldBoot_accepts_enum_cases_in_list(): void
    {
        $result = BootContext::Cli->shouldBoot([BootContext::Always, BootContext::Cli]);

        self::assertTrue($result);
    }

    public function test_pathPrefix_api_returns_api_prefix(): void
    {
        self::assertSame('/api', BootContext::Api->pathPrefix());
    }

    public function test_pathPrefix_admin_returns_admin_prefix(): void
    {
        self::assertSame('/admin', BootContext::Admin->pathPrefix());
    }

    public function test_pathPrefix_front_returns_null(): void
    {
        self::assertNull(BootContext::Front->pathPrefix());
    }

    public function test_backed_values_match_historic_magic_strings(): void
    {
        self::assertSame('always', BootContext::Always->value);
        self::assertSame('cli', BootContext::Cli->value);
        self::assertSame('front', BootContext::Front->value);
        self::assertSame('admin', BootContext::Admin->value);
        self::assertSame('api', BootContext::Api->value);
    }

    public function test_fromPath_matches_whole_segments_only(): void
    {
        self::assertSame(BootContext::Admin, BootContext::fromPath('/admin'));
        self::assertSame(BootContext::Api, BootContext::fromPath('/api'));
        self::assertSame(BootContext::Front, BootContext::fromPath('/administration'));
        self::assertSame(BootContext::Front, BootContext::fromPath('/apidocs'));
    }
}
