<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Theme\ThemeManager;
use PHPUnit\Framework\TestCase;

final class ThemeSchemeTest extends TestCase
{
    public function test_a_child_inherits_the_one_scheme_its_parent_declares(): void
    {
        self::assertSame(
            'dark',
            $this->themes('child', [
                'child' => ['extends' => 'kit'],
                'kit' => ['extends' => 'standard', 'scheme' => 'dark'],
                'standard' => [],
            ])->scheme(),
        );
    }

    public function test_a_theme_without_the_key_or_with_a_bad_value_paints_both(): void
    {
        self::assertNull(
            $this->themes('loop', [
                'loop' => ['extends' => 'other', 'scheme' => 'sepia'],
                'other' => ['extends' => 'loop'],
            ])->scheme(),
        );
        self::assertNull($this->themes('standard', ['standard' => []])->scheme());
    }

    /** @param array<string, array<string, mixed>> $manifests */
    private function themes(string $current, array $manifests): ThemeManager
    {
        $themes = $this
            ->getMockBuilder(ThemeManager::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getCurrentTheme', 'getThemeData'])
            ->getMock();
        $themes->method('getCurrentTheme')->willReturn($current);
        $themes->method('getThemeData')->willReturnCallback(static fn(string $key): ?array => $manifests[$key] ?? null);

        return $themes;
    }
}
