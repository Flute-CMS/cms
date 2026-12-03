<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\ServerExtensions;
use Flute\Admin\Packages\Server\Surfaces\ServerActionSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Servers\Contracts\ServerQuickAction;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\Values\Field;
use PHPUnit\Framework\TestCase;

final class ServerExtensionsTest extends TestCase
{
    /** @param null|\ArrayObject<int, int> $handled ids of the servers the action ran for */
    private static function probe(
        string $id,
        mixed $outcome,
        bool $applies = true,
        ?\ArrayObject $handled = null,
    ): ServerQuickAction {
        return new class($id, $outcome, $applies, $handled ?? new \ArrayObject()) implements ServerQuickAction {
            public function __construct(
                private readonly string $id,
                private readonly mixed $outcome,
                private readonly bool $applies,
                private readonly \ArrayObject $handled,
            ) {
            }

            public function getAction(Server $server, Actor $actor): ?QuickAction
            {
                return $this->applies ? new QuickAction($this->id, 'probe.label') : null;
            }

            public function handle(Server $server, FluteRequest $request): mixed
            {
                $this->handled[] = $server->id;

                return $this->outcome;
            }
        };
    }

    private static function server(): Server
    {
        $server = new Server();
        $server->id = 7;

        return $server;
    }

    /** @param array<string, ServerQuickAction> $byPermission */
    private static function register(
        array $byPermission,
        ?PageContext $ctx = null,
        ?ActionRegistry $into = null,
    ): ActionRegistry {
        $surfaces = new SurfaceRegistry();
        foreach ($byPermission as $permission => $probe) {
            $surfaces->add(SurfaceKeys::SERVER_QUICK_ACTION, $probe, null, $permission === '' ? null : $permission);
        }

        return ServerExtensions::actions(
            $into ?? new ActionRegistry(),
            $ctx ?? PageContext::permissive(),
            self::server(),
            '/admin/servers/7',
            new ServerCard($surfaces),
            Actor::guest(),
            static fn(): FluteRequest => FluteRequest::create('/admin/servers/7', 'POST'),
        );
    }

    private static function dispatch(ActionRegistry $registry, string $name): ActionResult
    {
        $descriptor = $registry->get($name);
        self::assertInstanceOf(ActionDescriptor::class, $descriptor);

        return $descriptor->run(
            PageContext::permissive(['id' => 7]),
            static fn(string $class): callable => new $class(),
        );
    }

    public function test_action_is_gated_on_managing_that_server_and_runs_the_provider(): void
    {
        $handled = new \ArrayObject();
        $probe = self::probe('example.sync', 'Synced', handled: $handled);
        $registry = self::register(['' => $probe]);
        $descriptor = $registry->get('example.sync');

        self::assertSame(['admin.servers'], $descriptor->permissions());
        self::assertSame('servers.update', $descriptor->recordGuard()['ability']);
        self::assertSame('admin.servers', $descriptor->recordGuard()['fallback']);

        $result = self::dispatch($registry, 'example.sync');

        self::assertSame([7], $handled->getArrayCopy());
        self::assertContains(
            ['event' => 'flute:toast', 'payload' => ['message' => 'Synced', 'type' => 'success']],
            $result->operations(),
        );
        self::assertSame('/admin/servers/7', $result->getLocation());
    }

    public function test_provider_may_answer_with_its_own_action_result(): void
    {
        $own = ActionResult::make()->toast('Queued', 'info');
        $registry = self::register(['' => self::probe('demos.record', $own)]);

        self::assertSame($own, self::dispatch($registry, 'demos.record'));
    }

    public function test_action_is_unreachable_without_the_provider_permission_or_when_it_does_not_apply(): void
    {
        $denied = new PageContext([], [], static fn(array $perms): bool => $perms !== ['admin.example']);

        $registry = self::register(['admin.example' => self::probe('example.sync', null)], $denied);
        self::assertFalse($registry->has('example.sync'));

        $registry = self::register(['' => self::probe('example.sync', null, applies: false)]);
        self::assertFalse($registry->has('example.sync'));
    }

    public function test_module_cannot_take_over_a_core_action_name(): void
    {
        $core = ActionDescriptor::make('deleteServer')->authorize('admin.servers');
        $probe = self::probe('deleteServer', null);

        $registry = self::register(['' => $probe], null, ( new ActionRegistry() )->register($core));

        self::assertSame($core, $registry->get('deleteServer'));
    }

    public function test_header_row_keeps_two_actions_and_sends_the_rest_to_the_menu(): void
    {
        $spread = ServerExtensions::spread([
            new QuickAction('hidden', 'probe.hidden', secondary: true),
            new QuickAction('first', 'probe.first'),
            new QuickAction('second', 'probe.second'),
            new QuickAction('third', 'probe.third', variant: 'danger', confirm: 'probe.sure'),
        ], 7);

        self::assertSame(['first', 'second'], array_column($spread['quickActions'], 'id'));
        self::assertSame(['third', 'hidden'], array_column($spread['moreActions'], 'action'));
        self::assertSame(
            ['danger' => true, 'rowId' => 7, 'confirm' => 'probe.sure'],
            array_intersect_key($spread['moreActions'][0], ['rowId' => 0, 'confirm' => 0, 'danger' => 0]),
        );
    }

    public function test_action_with_fields_never_runs_without_its_form(): void
    {
        $asks = new class implements ServerQuickAction {
            public function getAction(Server $server, Actor $actor): ?QuickAction
            {
                return new QuickAction('asks', 'probe.asks', fields: [new Field('note', 'probe.note')]);
            }

            public function handle(Server $server, FluteRequest $request): mixed
            {
                return 'ran';
            }
        };

        self::assertFalse(self::register(['' => $asks])->has('asks'));

        $spread = ServerExtensions::spread([
            new QuickAction('a', 'probe.a'),
            new QuickAction('b', 'probe.b'),
            $asks->getAction(self::server(), Actor::guest()),
        ], 7);

        self::assertArrayNotHasKey('action', $spread['moreActions'][0]);
        self::assertSame(ServerActionSurface::ID, $spread['moreActions'][0]['data']['flute-surface-open']);
        self::assertSame('7', $spread['moreActions'][0]['data']['row-id']);
    }
}
