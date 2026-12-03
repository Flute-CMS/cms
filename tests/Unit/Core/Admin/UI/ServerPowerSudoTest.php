<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages {
    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path = ''): string
        {
            return $path;
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin\UI {
    use Flute\Admin\Packages\Server\Pages\ServerViewPage;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Authorization\ElevationClass;
    use Flute\Tests\Support\FluteTestCase;

    /** Server power from the panel sits inside the sudo perimeter next to SudoGatedActionsTest; toggling the site row does not. */
    final class ServerPowerSudoTest extends FluteTestCase
    {
        public function test_panel_power_requires_elevation(): void
        {
            $ctx = new PageContext([], [], static fn(): bool => true);
            $actions = (new \ReflectionClass(ServerViewPage::class))
                ->newInstanceWithoutConstructor()
                ->actions($ctx);

            foreach (['panelStart', 'panelStop', 'panelRestart'] as $name) {
                self::assertTrue($actions->get($name)?->needsElevation($ctx) ?? false, $name);
                self::assertSame(ElevationClass::Strict, $actions->get($name)?->elevationClass(), $name);
            }
            self::assertFalse($actions->get('toggleServer')?->needsElevation($ctx) ?? true);
        }
    }
}
