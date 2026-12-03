<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Server;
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
use Throwable;

/**
 * What modules add to the admin server page: header badges, tabs and quick actions.
 * A provider that throws is skipped — one broken module must not blank the page.
 */
final class ServerCard
{
    /** Wire surface that runs server quick actions outside the admin. */
    public const ACTIONS_SURFACE = 'server.actions';

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * Highest severity first.
     *
     * @param null|callable(string): bool $can
     * @return list<Badge>
     */
    public function badges(Server $server, ?callable $can = null): array
    {
        $badges = [];
        foreach ($this->registry->providersAs(SurfaceKeys::SERVER_BADGE, ServerHeaderBadge::class, $can) as $provider) {
            try {
                $badge = $provider->provide($server);
            } catch (Throwable $e) {
                $this->warn('badge', $provider, $e);

                continue;
            }
            if ($badge instanceof Badge) {
                $badges[] = $badge;
            }
        }

        usort($badges, static fn(Badge $a, Badge $b): int => $b->severity <=> $a->severity);

        return $badges;
    }

    /**
     * @param null|callable(string): bool $can
     * @param bool $bodies false: the tabs alone, bodies left '' (a page that loads them when opened)
     * @param ?string $only the one tab of this id
     * @return list<array{tab: ServerTab, body: string}>
     */
    public function tabs(Server $server, ?callable $can = null, bool $bodies = true, ?string $only = null): array
    {
        $tabs = [];
        foreach ($this->registry->providersAs(SurfaceKeys::SERVER_TAB, ServerTabProvider::class, $can) as $provider) {
            try {
                $tab = $provider->getTab($server);
                if (!$tab instanceof ServerTab || $only !== null && $tab->id !== $only) {
                    continue;
                }
                $body = $bodies ? (string) $provider->render($server) : '';
            } catch (Throwable $e) {
                $this->warn('tab', $provider, $e);

                continue;
            }

            $tabs[] = ['tab' => $tab, 'body' => $body];
        }

        usort($tabs, static fn(array $a, array $b): int => $a['tab']->order <=> $b['tab']->order);

        return $tabs;
    }

    /**
     * @param null|callable(string): bool $can
     * @param string $place `QuickAction::PLACE_ADMIN` (the admin server card) or `PLACE_STAFF`; an action meant for the other is left out
     * @return list<array{action: QuickAction, provider: ServerQuickAction}>
     */
    public function quickActions(
        Server $server,
        Actor $actor,
        ?callable $can = null,
        string $place = QuickAction::PLACE_ADMIN,
    ): array {
        $actions = [];
        foreach ($this->registry->providersAs(
            SurfaceKeys::SERVER_QUICK_ACTION,
            ServerQuickAction::class,
            $can,
        ) as $provider) {
            try {
                $action = $provider->getAction($server, $actor);
            } catch (Throwable $e) {
                $this->warn('quick-action', $provider, $e);

                continue;
            }
            if ($action instanceof QuickAction && in_array($action->place, [QuickAction::PLACE_ANY, $place], true)) {
                $actions[] = ['action' => $action, 'provider' => $provider];
            }
        }

        usort($actions, static fn(array $a, array $b): int => $a['action']->order <=> $b['action']->order);

        return $actions;
    }

    /**
     * quickActions() as entries for a screen outside the admin, under the same gate: manage servers and change this one.
     *
     * @return list<array{action: QuickAction, run: callable(FluteRequest): mixed}>
     */
    public function runnable(Server $server, Actor $actor): array
    {
        if (
            !$actor->can('admin.servers')
            || !app(AdminAuthorization::class)->allowsRecord($server, 'servers.update', 'admin.servers')
        ) {
            return [];
        }

        return array_map(
            static fn(array $entry): array => [
                'action' => $entry['action'],
                'run' => static fn(FluteRequest $request): mixed => $entry['provider']->handle($server, $request),
            ],
            $this->quickActions($server, $actor, $actor->can(...), QuickAction::PLACE_STAFF),
        );
    }

    private function warn(string $kind, object $provider, Throwable $e): void
    {
        if (function_exists('logs')) {
            logs()->warning(sprintf('Server %s provider failed: %s', $kind, $e->getMessage()), [
                'provider' => $provider::class,
            ]);
        }
    }
}
