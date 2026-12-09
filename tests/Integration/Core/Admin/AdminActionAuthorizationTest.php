<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\AdminPackageFactory;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionExecutor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Surface\AdminSurfaceRegistry;
use Flute\Core\Authorization\PermissionRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PageInventory;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionProperty;
use stdClass;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Walks every action the core admin registers (pages by their routes, surfaces by their registry) and runs each
 * through the real ActionExecutor with its handler swapped for a spy and its record resolver made to find a record:
 * a viewer (`admin` + every `*.view`) is refused before the handler, a holder of the whole catalog reaches it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminActionAuthorizationTest extends IntegrationTestCase
{
    /** Actions a viewer may run, each with what keeps them harmless. */
    private const OPEN_TO_VIEWERS = [
        'NotificationPreferencesPage::saveNotificationPreferences' => 'the admin\'s own preferences',
        'PageListPage::openPageOnSite' => 'only redirects to a published page any visitor can open',
        'ServerViewPage::recheckServer' => 'drops a cached status, declared on admin.servers.view',
        'StructurePage::saveStructure' => 'gated per zone in the handler (AdminDynamicSaveGatesTest)',
    ];

    public function test_every_core_admin_action_refuses_a_viewer_and_runs_for_a_holder_of_every_permission(): void
    {
        [$viewer, $holder, $catalog] = $this->actors();

        $problems = [];
        foreach ($this->actions($holder) as $label => $descriptor) {
            $open = array_key_exists($label, self::OPEN_TO_VIEWERS);
            // No record resolves: the string permission has to refuse on its own.
            if ($this->reachesHandler($descriptor, $viewer, record: 'missing') !== $open) {
                $problems[] = $open
                    ? "{$label} is listed as open to viewers but refuses them"
                    : "{$label} runs for a viewer";
            }
            if (!$this->reachesHandler($descriptor, $holder)) {
                $unknown = array_diff(
                    [...$descriptor->permissions(), $descriptor->recordGuard()['fallback'] ?? ''],
                    $catalog,
                    [''],
                );
                $problems[] =
                    "{$label} refuses a holder of every permission; not in the catalog: " . implode(', ', $unknown);
            }
        }

        self::assertSame([], $problems);
    }

    public function test_every_record_guard_is_enforced_and_falls_back_to_a_permission_of_its_kind(): void
    {
        [, $holder, $catalog] = $this->actors();

        $problems = [];
        $guarded = 0;
        foreach ($this->actions($holder) as $label => $descriptor) {
            $guard = $descriptor->recordGuard();
            if ($guard === null) {
                continue;
            }
            $guarded++;
            if ($this->reachesHandler($descriptor, $holder, record: 'denied')) {
                $problems[] = "{$label} runs although its record gate denies";
            }
            $fallback = (string) $guard['fallback'];
            $readOnly = str_ends_with($guard['ability'], '.view');
            if (!in_array($fallback, $catalog, true) || !$readOnly && self::isViewPermission($fallback)) {
                $problems[] = "{$label} record guard {$guard['ability']} falls back to '{$fallback}'";
            }
        }

        self::assertGreaterThan(100, $guarded);
        self::assertSame([], $problems);
    }

    /**
     * @return array{PageContext, PageContext, list<string>}
     */
    private function actors(): array
    {
        $this->bootApp('/admin');
        // The panel initializes its packages (and so their surfaces) only for a signed-in admin.
        $packages = app(AdminPackageFactory::class);
        $packages->loadPackagesFromDirectory();
        $packages->initializePackages();

        $catalog = app(PermissionRegistry::class)->names();
        $views = array_values(array_filter($catalog, self::isViewPermission(...)));

        return [
            new PageContext([], [], static fn(array $p): bool => array_diff($p, $views) === []),
            new PageContext([], [], static fn(array $p): bool => array_diff($p, $catalog) === []),
            $catalog,
        ];
    }

    private static function isViewPermission(string $permission): bool
    {
        return $permission === 'admin' || str_ends_with($permission, '.view');
    }

    /**
     * @return array<string, ActionDescriptor>
     */
    private function actions(PageContext $ctx): array
    {
        $owners = [];
        foreach (PageInventory::registeredPages() as $page) {
            if (!str_starts_with($page['path'], 'app/Core/')) {
                continue;
            }
            $owner = new $page['class']();
            if ($owner instanceof Page) {
                $owners[$page['class']] = $owner;
            }
        }
        foreach (app(AdminSurfaceRegistry::class)->all() as $surface) {
            if (
                str_starts_with($surface::class, 'Flute\\Admin\\') || str_starts_with($surface::class, 'Flute\\Core\\')
            ) {
                $owners[$surface::class] = $surface;
            }
        }

        $actions = [];
        foreach ($owners as $class => $owner) {
            foreach ($owner->actions($ctx)->all() as $name => $descriptor) {
                $label = substr((string) strrchr('\\' . $class, '\\'), 1) . '::' . $name;
                self::assertArrayNotHasKey($label, $actions, "{$class} shares its short name with another owner");
                $actions[$label] = $descriptor;
            }
        }
        self::assertGreaterThan(250, count($actions));

        return $actions;
    }

    /**
     * True when the executor let the call through to the handler. `found`: the record gate decides by its fallback
     * permission; `missing`: no record resolves, so only the string permission gates; `denied`: the record gate refuses.
     */
    private function reachesHandler(ActionDescriptor $descriptor, PageContext $ctx, string $record = 'found'): bool
    {
        $ran = false;
        $spy = clone $descriptor;
        ( new ReflectionProperty(ActionDescriptor::class, 'handler') )->setValue($spy, static function () use (
            &$ran,
        ): ActionResult {
            $ran = true;

            return ActionResult::make()->withDedicatedAudit();
        });
        $guard = $spy->recordGuard();
        if ($guard !== null) {
            $guard['resolver'] = static fn(): ?object => $record === 'missing' ? null : new stdClass();
            ( new ReflectionProperty(ActionDescriptor::class, 'recordGuard') )->setValue($spy, $guard);
        }

        $recordGate = static function (object $found, string $ability, ?string $fallback) use ($ctx, $record): void {
            if ($record === 'denied' || $fallback === null || !$ctx->can($fallback)) {
                throw new AccessDeniedHttpException();
            }
        };

        try {
            ( new ActionExecutor(null, null, $recordGate) )->execute(
                ( new ActionRegistry() )->register($spy),
                $spy->name(),
                $ctx,
            );
        } catch (ActionUnauthorizedException|AccessDeniedHttpException) {
            return false;
        }

        return $ran;
    }
}
