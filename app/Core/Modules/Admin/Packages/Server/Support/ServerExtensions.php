<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Surfaces\ServerActionSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Servers\Contracts\ServerQuickAction;
use Flute\Core\Servers\ServerCard;
use Flute\Core\Support\FluteRequest;

final class ServerExtensions
{
    private const ROW_ACTIONS = 2;

    /** @return array{badges: list<Badge>, quickActions: list<QuickAction>, moreActions: list<array<string, mixed>>} */
    public static function header(PageContext $ctx, Server $server): array
    {
        $card = app(ServerCard::class);
        $can = self::gate($ctx);
        $actions = $ctx->can('admin.servers')
            ? array_column(
                self::runnable($card->quickActions($server, Actor::fromUser(user()->getCurrentUser()), $can)),
                'action',
            )
            : [];

        return ['badges' => $card->badges($server, $can), ...self::spread($actions, $server->id)];
    }

    /**
     * The header row keeps two quick actions; the rest come as «…» menu items.
     *
     * @param list<QuickAction> $actions
     * @return array{quickActions: list<QuickAction>, moreActions: list<array<string, mixed>>}
     */
    public static function spread(array $actions, int $serverId): array
    {
        usort($actions, static fn(QuickAction $a, QuickAction $b): int => $a->secondary <=> $b->secondary);

        return [
            'quickActions' => array_slice($actions, 0, self::ROW_ACTIONS),
            'moreActions' => array_map(
                static fn(QuickAction $action): array => (
                    [
                        'label' => $action->label,
                        'icon' => $action->icon,
                        'danger' => $action->variant === 'danger',
                    ]
                    + (
                        $action->fields === []
                            ? ['action' => $action->id, 'rowId' => $serverId, 'confirm' => $action->prompt()]
                            : ['data' => [
                                'flute-surface-open' => ServerActionSurface::ID,
                                'row-id' => (string) $serverId,
                                'surface-params' => ServerActionSurface::params($action),
                            ]]
                    )
                ),
                array_slice($actions, self::ROW_ACTIONS),
            ),
        ];
    }

    /**
     * The action whose form the modal asks, under the page's own gate; null when it has no fields or is not this viewer's.
     *
     * @return null|array{action: QuickAction, provider: ServerQuickAction}
     */
    public static function asked(PageContext $ctx, Server $server, string $id): ?array
    {
        $entries = app(ServerCard::class)->quickActions(
            $server,
            Actor::fromUser(user()->getCurrentUser()),
            self::gate($ctx),
        );
        foreach (self::runnable($entries) as $entry) {
            if ($entry['action']->id === $id && $entry['action']->fields !== []) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A link or a fragment is offered on the site only: the admin card has nowhere to open it.
     *
     * @param list<array{action: QuickAction, provider: ServerQuickAction}> $entries
     * @return list<array{action: QuickAction, provider: ServerQuickAction}>
     */
    private static function runnable(array $entries): array
    {
        return array_values(array_filter($entries, static fn(array $entry): bool => $entry['action']->runs()));
    }

    /** @return list<Component> */
    public static function tabs(PageContext $ctx, Server $server): array
    {
        $tabs = [];
        // Bodies are asked for when a tab is opened or about to be: each is a module's own queries.
        foreach (app(ServerCard::class)->tabs($server, self::gate($ctx), false) as $entry) {
            $count = $entry['tab']->count;
            $tabs[] = Component::make('tab')
                ->props([
                    'key' => $entry['tab']->id,
                    ...match ($count) {
                        null => ['label' => $entry['tab']->label],
                        0 => ['label' => $entry['tab']->label, 'fold' => true],
                        default => ['label' => $entry['tab']->label, 'badge' => $count],
                    },
                ])
                ->children([
                    Component::make(
                        'lazy',
                        'sv-module-' . preg_replace('/[^a-z0-9]+/i', '-', $entry['tab']->id),
                    )->props([
                        'src' => (string) url('/admin/servers/tab', ['id' => $server->id, 'tab' => $entry['tab']->id]),
                    ]),
                ]);
        }

        // In the rail the first shown of them carries the caption that sets module sections apart.
        foreach ($tabs as $tab) {
            if (!$tab->getProp('fold')) {
                $tab->props(['group' => 'admin-server.page.tabs_modules']);

                break;
            }
        }

        return $tabs;
    }

    /**
     * Quick actions as page actions; each also needs the right to manage this server.
     *
     * @param string $pageUrl where the admin lands after an action that answered with no result of its own
     * @param null|callable(): FluteRequest $request
     */
    public static function actions(
        ActionRegistry $registry,
        PageContext $ctx,
        Server $server,
        string $pageUrl,
        ?ServerCard $card = null,
        ?Actor $actor = null,
        ?callable $request = null,
    ): ActionRegistry {
        $card ??= app(ServerCard::class);
        $actor ??= Actor::fromUser(user()->getCurrentUser());
        $request ??= static fn(): FluteRequest => request();

        foreach (self::runnable($card->quickActions($server, $actor, self::gate($ctx))) as $entry) {
            // A module never replaces an action of the page itself; one with fields runs from its form only.
            if ($registry->has($entry['action']->id) || $entry['action']->fields !== []) {
                continue;
            }

            $provider = $entry['provider'];
            $registry->register(ActionDescriptor::make($entry['action']->id)
                ->authorize('admin.servers')
                ->authorizeRecord(static fn(): ?object => $server, 'servers.update', 'admin.servers')
                ->requiresElevation($entry['action']->elevated)
                ->handler(static function () use ($provider, $server, $request, $pageUrl): ActionResult {
                    $outcome = $provider->handle($server, $request());

                    if ($outcome instanceof ActionResult) {
                        return $outcome;
                    }

                    $result = ActionResult::make()->location($pageUrl);

                    return is_string($outcome) && $outcome !== '' ? $result->toast($outcome) : $result;
                }));
        }

        return $registry;
    }

    /** @return callable(string): bool */
    private static function gate(PageContext $ctx): callable
    {
        return static fn(string $permission): bool => $ctx->can($permission);
    }
}
