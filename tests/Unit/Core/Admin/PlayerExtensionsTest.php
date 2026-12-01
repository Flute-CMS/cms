<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Players\Support\PlayerExtensions;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\PlayerQuickAction;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\Values\Field;
use PHPUnit\Framework\TestCase;

final class PlayerExtensionsTest extends TestCase
{
    /** @param \ArrayObject<int, int> $handled */
    private static function probe(
        QuickAction $action,
        \ArrayObject $handled,
        mixed $outcome = 'Banned',
    ): PlayerQuickAction {
        return new class($action, $handled, $outcome) implements PlayerQuickAction {
            public function __construct(
                private readonly QuickAction $action,
                private readonly \ArrayObject $handled,
                private readonly mixed $outcome,
            ) {
            }

            public function getAction(Player $player, Actor $actor): ?QuickAction
            {
                return $player->id === 5 ? $this->action : null;
            }

            public function handle(Player $player, FluteRequest $request): mixed
            {
                $this->handled[] = $player->id;

                return $this->outcome;
            }
        };
    }

    /**
     * @param array<string, PlayerQuickAction> $byPermission
     * @param list<string> $granted
     */
    private static function register(
        array $byPermission,
        array $granted = ['admin.users'],
        int $playerId = 5,
        ?User $linked = null,
        ?ActionRegistry $into = null,
    ): ActionRegistry {
        $surfaces = new SurfaceRegistry();
        foreach ($byPermission as $permission => $probe) {
            $surfaces->add(SurfaceKeys::PLAYER_QUICK_ACTION, $probe, null, $permission === '' ? null : $permission);
        }
        $player = new Player();
        $player->id = $playerId;

        return PlayerExtensions::actions(
            $into ?? new ActionRegistry(),
            new PageContext([], [], static fn(array $perms): bool => array_diff($perms, $granted) === []),
            $player,
            $linked,
            '/admin/players/5',
            new PlayerCard($surfaces, new PlayerTimeline($surfaces)),
            null,
            static fn(): FluteRequest => FluteRequest::create('/admin/players/5', 'POST'),
        );
    }

    private static function dispatch(ActionRegistry $registry, string $name): ActionResult
    {
        $descriptor = $registry->get($name);
        self::assertInstanceOf(ActionDescriptor::class, $descriptor);

        return $descriptor->run(PageContext::permissive(), static fn(string $class): callable => new $class());
    }

    public function test_module_action_becomes_a_page_action_gated_on_managing_players(): void
    {
        $handled = new \ArrayObject();
        $linked = new User();
        $linked->id = 9;
        $registry = self::register(['' => self::probe(
            new QuickAction('example.ban', 'Ban', elevated: true),
            $handled,
        )], linked: $linked);
        $descriptor = $registry->get('example.ban');

        self::assertSame(['admin.users'], $descriptor->permissions());
        self::assertFalse($descriptor->isAuthorized(new PageContext([], [], static fn(): bool => false)));
        self::assertTrue($descriptor->needsElevation(PageContext::permissive()));
        self::assertSame('users.edit', $descriptor->recordGuard()['ability']);
        self::assertSame($linked, $descriptor->recordGuard()['resolver'](PageContext::permissive()));

        $result = self::dispatch($registry, 'example.ban');

        self::assertSame([5], $handled->getArrayCopy());
        self::assertContains(
            ['event' => 'flute:toast', 'payload' => ['message' => 'Banned', 'type' => 'success']],
            $result->operations(),
        );
        self::assertSame('/admin/players/5', $result->getLocation());
    }

    public function test_action_is_unreachable_without_the_provider_permission_or_when_it_does_not_apply(): void
    {
        $handled = new \ArrayObject();
        $probe = self::probe(new QuickAction('example.ban', 'Ban'), $handled);

        self::assertFalse(self::register(['admin.example' => $probe])->has('example.ban'));
        self::assertTrue(self::register(['admin.example' => $probe], ['admin.users', 'admin.example'])->has(
            'example.ban',
        ));
        self::assertFalse(self::register(['' => $probe], playerId: 6)->has('example.ban'));
    }

    public function test_an_action_that_asks_input_or_leads_elsewhere_is_no_page_action(): void
    {
        $handled = new \ArrayObject();
        $registry = self::register([
            '' => self::probe(new QuickAction('example.grant', 'Grant', fields: [new Field(
                'note',
                'Note',
                Field::TEXT,
            )]), $handled),
            'x' => self::probe(new QuickAction('example.open', 'Open', url: '/example'), $handled),
        ], ['admin.users', 'x']);

        self::assertFalse($registry->has('example.grant'), 'it runs from the window that asks its fields');
        self::assertFalse($registry->has('example.open'));
    }

    public function test_module_cannot_take_over_a_page_action_and_may_answer_with_its_own_result(): void
    {
        $own = ActionResult::make()->toast('Queued', 'info');
        $core = ActionDescriptor::make('mergePlayer')->authorize('admin.users');
        $registry = self::register(
            [
                '' => self::probe(new QuickAction('mergePlayer', 'Hijack'), new \ArrayObject()),
                'x' => self::probe(new QuickAction('demos.record', 'Record'), new \ArrayObject(), $own),
            ],
            ['admin.users', 'x'],
            into: ( new ActionRegistry() )->register($core),
        );

        self::assertSame($core, $registry->get('mergePlayer'));
        self::assertSame($own, self::dispatch($registry, 'demos.record'));
    }
}
