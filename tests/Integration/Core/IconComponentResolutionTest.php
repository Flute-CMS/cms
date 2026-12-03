<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Icons\Components\IconComponent;
use Flute\Core\Template\FluteBladeApplication;
use Flute\Tests\Support\IntegrationTestCase;
use Illuminate\Container\Container;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IconComponentResolutionTest extends IntegrationTestCase
{
    public function test_default_resolution_preserves_blade_and_container_extensions(): void
    {
        $this->bootApp('/');
        template();
        $container = Container::getInstance();
        self::assertInstanceOf(FluteBladeApplication::class, $container);
        self::assertTrue($container->usesComponentDefaults(IconComponent::class));

        $attributes = ['path' => 'sl.linear.home', 'class' => 'home-icon', 'height' => '2em'];
        $icon = IconComponent::resolve($attributes);
        self::assertSame('1em', $icon->width);
        self::assertSame('2em', $icon->height);
        self::assertSame('img', $icon->role);
        self::assertSame('currentColor', $icon->fill);
        self::assertSame('home-icon', $icon->class);

        IconComponent::resolveComponentsUsing(static function (string $class, array $data) use (
            $attributes,
            $icon,
        ): IconComponent {
            self::assertSame(IconComponent::class, $class);
            self::assertSame($attributes, $data);

            return $icon;
        });
        try {
            self::assertSame($icon, IconComponent::resolve($attributes));
        } finally {
            IconComponent::resolveComponentsUsing(null);
        }

        $container->when(IconComponent::class)->needs('$width')->give('3em');
        self::assertSame('3em', IconComponent::resolve($attributes)->width);

        $container->resolving(IconComponent::class, static function (IconComponent $component): void {
            $component->role = 'presentation';
        });
        self::assertSame('presentation', IconComponent::resolve($attributes)->role);
    }
}
