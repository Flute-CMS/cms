<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Enums;

use Flute\Core\Enums\AppEnvironment;
use PHPUnit\Framework\TestCase;

final class AppEnvironmentTest extends TestCase
{
    public function test_isDev_development_returns_true(): void
    {
        self::assertTrue(AppEnvironment::Development->isDev());
    }

    public function test_isDev_dev_returns_true(): void
    {
        self::assertTrue(AppEnvironment::Dev->isDev());
    }

    public function test_isDev_local_returns_true(): void
    {
        self::assertTrue(AppEnvironment::Local->isDev());
    }

    public function test_isDev_test_returns_true(): void
    {
        self::assertTrue(AppEnvironment::Test->isDev());
    }

    public function test_isDev_production_returns_false(): void
    {
        self::assertFalse(AppEnvironment::Production->isDev());
    }

    public function test_fromName_known_value_returns_matching_case(): void
    {
        self::assertSame(AppEnvironment::Local, AppEnvironment::fromName('local'));
    }

    public function test_fromName_is_case_insensitive(): void
    {
        self::assertSame(AppEnvironment::Development, AppEnvironment::fromName('DEVELOPMENT'));
    }

    public function test_fromName_unknown_value_falls_back_to_production(): void
    {
        self::assertSame(AppEnvironment::Production, AppEnvironment::fromName('staging'));
    }

    public function test_fromName_null_falls_back_to_production(): void
    {
        self::assertSame(AppEnvironment::Production, AppEnvironment::fromName(null));
    }

    public function test_fromName_empty_string_falls_back_to_production(): void
    {
        self::assertSame(AppEnvironment::Production, AppEnvironment::fromName(''));
    }
}
