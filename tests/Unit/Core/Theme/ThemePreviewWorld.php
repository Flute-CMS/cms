<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

/** Mutable state the namespace-local helper stand-ins of ThemePreviewTest read. */
final class ThemePreviewWorld
{
    public static bool $admin = false;

    /** @var array<string, string> */
    public static array $headers = [];

    /** @var array<string, string> */
    public static array $query = [];

    public static ?int $user = null;

    /** @var list<string> */
    public static array $rights = [];

    /** @var array<string, mixed> */
    public static array $cache = [];

    /** @var array<string, string> */
    public static array $cookies = [];

    public static bool $demo = false;
}
