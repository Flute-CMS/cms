<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Shell\ProductShell;
use Flute\Core\Players\Contracts\AdminNavProvider;
use Flute\Core\Players\Values\NavContribution;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A module's screens fold into one sidebar row whose tabs follow what the actor may open.
 * Own process: the shell reads module rows only where the global app() exists.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProductShellModuleTabsTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once \BASE_PATH . 'tests/Support/isolated_app.php';

        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::ADMIN_NAV, new class implements AdminNavProvider {
            public function navItems(): array
            {
                return array_map(
                    static fn(string $n, int $order): NavContribution => new NavContribution(
                        'activities',
                        "example-{$n}",
                        "Example {$n}",
                        'sl.linear.widget',
                        "/admin/example/{$n}",
                        "example.{$n}",
                        $order,
                    ),
                    ['one', 'two', 'three', 'four'],
                    [1, 2, 3, 4],
                );
            }
        });
        $GLOBALS['__isolated_services'] = [SurfaceRegistry::class => $registry];
    }

    public function test_the_row_leads_to_the_first_tab_the_actor_may_open(): void
    {
        $row = $this->row(static fn(string $cap): bool => in_array(
            $cap,
            ['example.two', 'example.three', 'example.four'],
            true,
        ));

        self::assertNotNull($row, 'a row the actor reaches through a later tab stays visible');
        self::assertSame('/admin/example/two', $row['href']);
        self::assertSame('example.two', $row['permission']);
        self::assertSame(
            ['/admin/example/two', '/admin/example/three', '/admin/example/four'],
            array_column($row['tabs'], 'href'),
        );
        // The other open tab lights the row; a closed one does not.
        self::assertSame(['/admin/example/three', '/admin/example/four'], $row['also']);
    }

    public function test_a_row_without_an_open_tab_is_hidden(): void
    {
        self::assertNull($this->row(static fn(string $cap): bool => $cap === 'admin.boss'));
    }

    /** @param callable(string): bool $can */
    private function row(callable $can): ?array
    {
        foreach (ProductShell::navigationFor($can) as $group) {
            foreach ($group['items'] as $item) {
                if ($item['key'] === 'example-one') {
                    return $item;
                }
            }
        }

        return null;
    }
}
