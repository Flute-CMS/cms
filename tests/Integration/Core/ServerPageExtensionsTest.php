<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Servers\Contracts\ServerHeaderBadge;
use Flute\Core\Servers\Contracts\ServerQuickAction;
use Flute\Core\Servers\Contracts\ServerTabProvider;
use Flute\Core\Servers\Values\ServerTab;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServerPageExtensionsTest extends IntegrationTestCase
{
    /** @var list<object> */
    private array $created = [];

    public function test_server_page_shows_what_a_module_adds_and_runs_its_action(): void
    {
        $app = $this->bootApp('/admin/servers');
        $app->get(DatabaseConnection::class)->getOrm();

        try {
            $server = new Server();
            $server->name = 'PHPUnit seam server';
            $server->ip = '127.0.0.1';
            $server->port = 27015;
            $server->mod = '730';
            $server->enabled = false;
            $server->save();
            $this->created[] = $server;
            $this->becomeBoss();
            $app->get(AdminPanel::class)->initialize();

            $action = new class implements ServerQuickAction {
                public ?int $handled = null;

                public function getAction(Server $server, Actor $actor): ?QuickAction
                {
                    return new QuickAction('probe.sync', 'SEAM-ACTION-41c7', 'sl.linear.refresh');
                }

                public function handle(Server $server, FluteRequest $request): mixed
                {
                    $this->handled = $server->id;

                    return 'SEAM-DONE';
                }
            };
            $surfaces = $app->get(SurfaceRegistry::class);
            $surfaces->add(SurfaceKeys::SERVER_QUICK_ACTION, $action);
            $surfaces->add(SurfaceKeys::SERVER_BADGE, new class implements ServerHeaderBadge {
                public function provide(Server $server): ?Badge
                {
                    return new Badge('probe', 'SEAM-BADGE-9d02', Badge::TONE_WARNING);
                }
            });
            $surfaces->add(SurfaceKeys::SERVER_TAB, new class implements ServerTabProvider {
                public function getTab(Server $server): ?ServerTab
                {
                    return new ServerTab('probe', 'SEAM-TAB-77aa');
                }

                public function render(Server $server): mixed
                {
                    return '<p>SEAM-BODY-' . $server->id . '</p>';
                }
            });

            $page = new ServerViewPage();
            $ctx = PageContext::permissive(['id' => $server->id], ['id' => (string) $server->id]);
            $html = json_encode($page->schema($ctx)->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            self::assertStringContainsString('SEAM-BADGE-9d02', $html);
            self::assertStringContainsString('flute-badge--warning', $html);
            self::assertStringContainsString('data-flute-action=\"probe.sync\"', $html);
            self::assertStringContainsString('SEAM-ACTION-41c7', $html);
            self::assertStringContainsString('SEAM-TAB-77aa', $html);
            // The body is not on the page: the tab asks for it when opened.
            self::assertStringNotContainsString('SEAM-BODY-', $html);
            self::assertStringContainsString('/admin/servers/tab?id=' . $server->id . '&tab=probe', $html);
            $_GET = ['id' => (string) $server->id, 'tab' => 'probe'];
            $body = app(\Flute\Admin\Packages\Server\Controllers\ServerTabController::class)->show(
                FluteRequest::createFromGlobals(),
            );
            self::assertStringContainsString('SEAM-BODY-' . $server->id, (string) $body->getContent());

            $descriptor = $page->actions($ctx)->get('probe.sync');
            self::assertNotNull($descriptor, 'действие модуля не стало действием страницы');
            $result = $descriptor->run($ctx, static fn(string $class) => $app->get($class));

            self::assertSame($server->id, $action->handled);
            self::assertStringEndsWith('/admin/servers/' . $server->id, (string) $result->getLocation());
        } finally {
            foreach (array_reverse($this->created) as $row) {
                $row->delete();
            }
        }
    }

    private function becomeBoss(): void
    {
        $permission = Permission::query()->where(['name' => 'admin.boss'])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_seam_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Seam Admin';
        $user->email = 'phpunit_seam_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        $user->addRole($role);
        $user->save();
        array_push($this->created, $role, $user);

        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }
}
