<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\AdminPanel;
use Flute\Admin\Packages\Server\Pages\ServerDeliveriesPage;
use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\Packages\Server\Support\DeliveryActions;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\ComponentRenderer;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\DeliveryStatus;
use Flute\Core\Servers\Events\CommandDeliveryFinished;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The deliveries screen and the server-page tab: what they show, and who may retry or cancel. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServerDeliveriesScreenTest extends IntegrationTestCase
{
    /** @var list<object> */
    private array $created = [];

    /** @var list<int> */
    private array $servers = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $id) {
            db()->delete('command_deliveries', ['server_id' => $id])->run();
            db()->delete('audit_logs', ['entity' => 'command_delivery'])->run();
        }
        foreach (array_reverse($this->created) as $row) {
            $row->delete();
        }

        parent::tearDown();
    }

    public function test_screen_and_server_tab_show_problem_deliveries_and_admin_retries_and_cancels(): void
    {
        $app = $this->bootApp('/admin/servers/deliveries');
        $app->get(DatabaseConnection::class)->getOrm();
        $server = $this->server('PHPUnit deliveries A');
        $quiet = $this->server('PHPUnit deliveries B');
        $this->signIn('admin.boss');
        $app->get(AdminPanel::class)->initialize();

        $queue = app(CommandDeliveryQueue::class);
        $failed = $queue->enqueueAction(
            $server->id,
            'group.add',
            ['group' => 'vip-7c1d'],
            'rewards',
            dedupeKey: 'grant:812:add',
        )->id;
        db()->update(
            'command_deliveries',
            ['status' => 'failed', 'last_error' => 'unsupported_action'],
            ['id' => $failed],
        )->run();
        $fresh = $queue->enqueueCommand($server->id, 'say FRESH-5e0a', 'phpunit')->id;
        $stuck = $queue->enqueueCommand($server->id, 'say STUCK-91bb', 'phpunit')->id;
        db()->update(
            'command_deliveries',
            ['created_at' => new \DateTimeImmutable('-1 hour')],
            ['id' => $stuck],
        )->run();
        $done = $queue->enqueueCommand($server->id, 'say DONE-33fa', 'phpunit')->id;
        db()->update('command_deliveries', ['status' => 'done'], ['id' => $done])->run();

        $this->freshRequest($app);

        $page = new ServerDeliveriesPage();
        $render =
            static fn(array $query): string => app(ComponentRenderer::class)->render($page->schema(PageContext::permissive($query, [])));

        $html = $render([ServerDeliveriesPage::TABLE . '_filters' => ['server' => (string) $server->id]]);
        self::assertStringContainsString('vip-7c1d', $html);
        self::assertStringContainsString('STUCK-91bb', $html);
        self::assertStringContainsString('PHPUnit deliveries A', $html);
        self::assertStringContainsString(DeliveryStatus::reasonLabel('unsupported_action'), $html);
        self::assertStringContainsString(DeliveryActions::RETRY, $html);
        self::assertStringContainsString(DeliveryActions::CANCEL, $html);
        self::assertStringNotContainsString('FRESH-5e0a', $html, 'a delivery just queued is not a problem yet');
        self::assertStringNotContainsString('DONE-33fa', $html);

        $all = $render(['server' => (string) $server->id, 'status' => 'all']);
        self::assertStringContainsString('FRESH-5e0a', $all);
        self::assertStringContainsString('DONE-33fa', $all);

        $bySource = $render(['source' => 'rewards', 'q' => 'grant:812']);
        self::assertStringContainsString('vip-7c1d', $bySource);
        self::assertStringNotContainsString('STUCK-91bb', $bySource);

        self::assertStringContainsString(
            (string) __('admin-server.deliveries.empty'),
            app(ComponentRenderer::class)->renderComponent(ServerDeliveriesPage::table(
                [],
                ServerDeliveriesPage::SERVER_TABLE,
                $quiet->id,
                true,
            )),
        );
        self::assertStringContainsString(
            (string) __('admin.empty.no_results'),
            $render(['server' => (string) $quiet->id, 'q' => 'nothing-like-this']),
        );

        $view = new ServerViewPage();
        $ctx = PageContext::permissive(['id' => $server->id], ['id' => (string) $server->id]);
        $tab = json_encode($view->schema($ctx)->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString((string) __('admin-server.deliveries.tab'), $tab);
        // Its body comes when the tab is opened.
        self::assertStringNotContainsString('vip-7c1d', $tab);
        $_GET = ['id' => (string) $server->id, 'tab' => 'deliveries'];
        $tab = (string) app(\Flute\Admin\Packages\Server\Controllers\ServerTabController::class)
            ->show(\Flute\Core\Support\FluteRequest::createFromGlobals())
            ->getContent();
        self::assertStringContainsString('vip-7c1d', $tab);
        self::assertStringContainsString(DeliveryActions::RETRY, $tab);
        self::assertNotNull($view->actions($ctx)->get(DeliveryActions::RETRY));

        $events = [];
        events()->addListener(CommandDeliveryFinished::NAME, static function (CommandDeliveryFinished $e) use (
            &$events,
        ): void {
            $events[] = $e->deliveryId . ':' . $e->status . ':' . $e->reason;
        });
        $run = static fn(string $action, array $input) => $page->actions(PageContext::permissive($input, []))->get(
            $action,
        )->run(PageContext::permissive($input, []), static fn(string $class) => $app->get($class));

        $run(DeliveryActions::RETRY, ['id' => $failed]);
        self::assertSame('pending', $queue->status($failed));

        $run(DeliveryActions::BULK_CANCEL, ['selected' => [$stuck, $done, 999999999]]);
        self::assertSame('expired', $queue->status($stuck));
        self::assertSame('done', $queue->status($done), 'a finished delivery cannot be cancelled');
        self::assertSame([$stuck . ':expired:cancelled'], $events);
        self::assertStringNotContainsString(
            'STUCK-91bb',
            $render(['server' => (string) $server->id]),
            'a cancelled delivery is settled',
        );

        $audit = db()
            ->select('action', 'entity_id')
            ->from('audit_logs')
            ->where('entity', 'command_delivery')
            ->orderBy('id')
            ->fetchAll();
        self::assertSame(
            [['admin.server.delivery_retried', (string) $failed], ['admin.server.delivery_cancelled', (string) $stuck]],
            array_map(static fn(array $r): array => [$r['action'], (string) $r['entity_id']], $audit),
        );
    }

    public function test_without_the_right_to_manage_servers_nothing_is_retried_or_cancelled(): void
    {
        $app = $this->bootApp('/admin/servers/deliveries');
        $app->get(DatabaseConnection::class)->getOrm();
        $server = $this->server('PHPUnit deliveries C');
        $this->signIn('admin.boss');
        $app->get(AdminPanel::class)->initialize();
        $this->signIn('admin.servers.view');

        $queue = app(CommandDeliveryQueue::class);
        $failed = $queue->enqueueCommand($server->id, 'say NOPE-4d2e', 'phpunit')->id;
        db()->update(
            'command_deliveries',
            ['status' => 'failed', 'created_at' => new \DateTimeImmutable('-1 hour')],
            ['id' => $failed],
        )->run();
        $pending = $queue->enqueueCommand($server->id, 'say KEEP-8a10', 'phpunit')->id;

        DeliveryActions::run(PageContext::permissive(['id' => $failed], []), 'retry', ServerDeliveriesPage::TABLE);
        DeliveryActions::run(
            PageContext::permissive(['selected' => [$pending]], []),
            'cancel',
            ServerDeliveriesPage::TABLE,
        );

        self::assertSame('failed', $queue->status($failed));
        self::assertSame('pending', $queue->status($pending));
        self::assertSame(
            [],
            db()
                ->select('id')
                ->from('audit_logs')
                ->where('entity', 'command_delivery')
                ->where(
                    'entity_id',
                    'in',
                    new \Cycle\Database\Injection\Parameter([(string) $failed, (string) $pending]),
                )
                ->fetchAll(),
        );

        $this->freshRequest($app);
        $ctx = new PageContext(
            [ServerDeliveriesPage::TABLE . '_filters' => ['server' => (string) $server->id]],
            [],
            static fn(array $permissions): bool => user()->can($permissions[0]),
        );
        $html = app(ComponentRenderer::class)->render(( new ServerDeliveriesPage() )->schema($ctx));
        self::assertStringContainsString('NOPE-4d2e', $html, 'a viewer still sees the problem');
        self::assertStringNotContainsString(DeliveryActions::RETRY, $html);
    }

    private function freshRequest(object $app): void
    {
        $id = user()->getCurrentUser()->id;
        $app->get(DatabaseConnection::class)->getOrm()->getHeap()->clean();
        user()->clearCurrentUser();
        user()->setCurrentUser(User::findByPK($id));
    }

    private function server(string $name): Server
    {
        $server = new Server();
        $server->name = $name;
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = '730';
        $server->enabled = false;
        $server->save();
        app(ServerConnectTokenService::class)->reset($server);
        $this->created[] = $server;
        $this->servers[] = $server->id;

        return $server;
    }

    private function signIn(string $permissionName): void
    {
        $permission = Permission::query()->where(['name' => $permissionName])->fetchOne();
        self::assertInstanceOf(Permission::class, $permission);

        $role = new Role();
        $role->name = 'phpunit_deliveries_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();

        $user = new User();
        $user->name = 'PHPUnit Deliveries Admin';
        $user->email = 'phpunit_deliveries_' . bin2hex(random_bytes(3)) . '@example.test';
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
