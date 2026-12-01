<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Menu;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\Contracts\LinkMenuContributor;
use Flute\Core\Api\GameLink\LinkWallet;
use Flute\Core\Resilience\Locks;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * The declarative in-game menu: contributors describe items; a posted id is looked up again in the player's tree.
 * The plugin supplies only an id, never an action, so a forged id finds nothing.
 */
final class LinkMenuService
{
    public const ROOT = 'root';

    public const ID_PATTERN = '/^[a-z0-9][a-z0-9_.:-]{0,127}$/';

    private const TYPES = ['page', 'button', 'info', 'toggle'];

    private const REVISION_KEY = 'link.menu.revision';

    /** @var list<LinkMenuContributor> */
    private array $contributors = [];

    public function __construct(
        private readonly SurfaceRegistry $registry,
        private readonly CommandDeliveryQueue $queue,
        private readonly LinkWallet $wallet,
        private readonly MenuOverrides $overrides,
    ) {
    }

    /** Opaque; changes when contributors change or {@see bump()} is called. */
    public function version(): string
    {
        $classes = array_map(
            static fn(object $c): string => $c::class,
            $this->registry->providers(SurfaceKeys::LINK_MENU_CONTRIBUTOR),
        );

        try {
            $revision = (string) cache()->get(self::REVISION_KEY, '0');
        } catch (Throwable) {
            $revision = '0';
        }

        return substr(hash('sha256', implode('|', $classes) . '#' . $revision), 0, 12);
    }

    /** Tell every plugin to drop its cached menus on the next sync. */
    public static function bump(): void
    {
        cache()->set(self::REVISION_KEY, bin2hex(random_bytes(4)));
    }

    /** @return array<string, mixed> the tree as served to the plugin */
    public function render(MenuContext $context): array
    {
        return ( new MenuRenderer() )->node($this->tree($context), $context);
    }

    /**
     * Full tree with server-side action definitions and `_owner` tags, admin
     * overrides applied. `$withHidden` keeps hidden items flagged `_hidden` (admin).
     *
     * @return array<string, mixed>
     */
    public function tree(MenuContext $context, bool $withHidden = false): array
    {
        $this->contributors = $this->registry->providersAs(
            SurfaceKeys::LINK_MENU_CONTRIBUTOR,
            LinkMenuContributor::class,
        );

        $root = ['id' => self::ROOT, 'type' => 'page', 'label' => $context->t('gamelink.menu.title'), 'items' => []];
        $nested = [];

        foreach ($this->contributors as $owner => $contributor) {
            try {
                $items = $context->inLocale(static fn(): array => $contributor->items($context));
            } catch (Throwable $e) {
                logs()->warning('gamelink.menu.contributor_failed', [
                    'contributor' => $contributor::class,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            foreach ($items as $item) {
                if (!is_array($item) || !is_string($item['id'] ?? null)) {
                    continue;
                }

                $item = self::tag($item, $owner, $contributor::class);
                if (is_string($item['parent'] ?? null)) {
                    $nested[] = $item;
                } else {
                    $root['items'][] = $item;
                }
            }
        }

        foreach ($nested as $item) {
            $parent = $item['parent'];
            unset($item['parent']);
            if (!self::attach($root, $parent, $item)) {
                $root['items'][] = $item;
            }
        }

        $seen = [];

        return $this->overrides->apply(
            self::finish($root, $seen, $context) ?? $root,
            $this->overrides->for($context->server->id),
            $context->locale,
            $withHidden,
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function dispatch(MenuContext $context, string $itemId, array $payload): array
    {
        // A retried click answers what the first one did, even when that click hid or disabled the item.
        $replayKey = self::replayKey($context, $itemId, $payload);
        $stored = $replayKey !== null ? cache()->get($replayKey) : null;
        if (is_array($stored)) {
            return self::result($stored);
        }

        $item = self::find($this->tree($context), $itemId);
        if ($item === null || in_array($item['type'], ['page', 'info'], true)) {
            throw ApiException::unknownMenuItem($itemId);
        }

        if (!empty($item['disabled'])) {
            throw ApiException::menuItemDisabled((string) ( $item['reason'] ?? '' ));
        }

        $owner = $this->contributors[$item['_owner']] ?? null;
        if ($item['type'] === 'toggle') {
            return self::result($context->inLocale(
                static fn(): array => $owner?->handle($itemId, $context, $payload) ?? [],
            ));
        }

        $action = (array) ( $item['action'] ?? [] );
        if (( $action['type'] ?? null ) === 'confirm') {
            if (empty($payload['confirmed'])) {
                return self::result([
                    'result' => 'confirm',
                    'confirm' => ['text' => (string) ( $action['text'] ?? '' )],
                ]);
            }

            $action = (array) ( $action['then'] ?? [] );
        }

        $result = self::result(match ($action['type'] ?? null) {
            'command', 'link_action' => $this->deliver($context, $action)
                + [
                    'message' => $action['message'] ?? $context->t('gamelink.menu.done'),
                    'refresh' => true,
                ],
            'charge_and_deliver' => $this->chargeAndDeliver($context, $item, $action, $payload),
            'open_url' => ['open_url' => [
                'url' => (string) ( $action['url'] ?? '' ),
                'mode' => ( $action['mode'] ?? 'hint' ) === 'qr' ? 'qr' : 'hint',
            ]],
            'custom' => $context->inLocale(static fn(): array => $owner?->handle($itemId, $context, $payload) ?? []),
            default => ['result' => 'error', 'message' => $context->t('gamelink.menu.unsupported')],
        });
        if (( $action['type'] ?? null ) === 'custom' && $replayKey !== null) {
            cache()->set($replayKey, $result, 600);
        }

        return $result;
    }

    /** @param array<string, mixed> $payload */
    private static function replayKey(MenuContext $context, string $itemId, array $payload): ?string
    {
        $requestId = is_string($payload['request_id'] ?? null) ? mb_substr($payload['request_id'], 0, 64) : '';

        return $requestId === ''
            ? null
            : 'link.menu.req.'
            . hash('sha256', implode('|', [
                $context->server->id,
                $context->user->id ?? 0,
                $context->identity->type,
                $context->identity->value,
                $itemId,
                $requestId,
            ]));
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $action
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function chargeAndDeliver(MenuContext $context, array $item, array $action, array $payload): array
    {
        if ($context->user === null) {
            return ['result' => 'error', 'message' => $context->t('gamelink.menu.link_first')];
        }

        $replayKey = self::replayKey($context, (string) $item['id'], $payload);
        if ($replayKey === null) {
            return $this->charge($context, $item, $action, null);
        }

        $lock = Locks::acquire($replayKey . '.lock', 30);
        if ($lock === null) {
            throw ApiException::idempotencyConflict('This request is still being processed.');
        }

        try {
            $stored = cache()->get($replayKey);
            if (is_array($stored)) {
                return $stored;
            }
            $result = $this->charge($context, $item, $action, substr($replayKey, strlen('link.menu.req.')));
            cache()->set($replayKey, $result, 600);

            return $result;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function charge(MenuContext $context, array $item, array $action, ?string $once): array
    {
        try {
            $this->wallet->charge(
                $context->user,
                LinkWallet::parseAmount($action['amount'] ?? null),
                (string) ( $item['label'] ?? $item['id'] ),
                'menu:' . $item['id'],
                $context->server,
                function () use ($context, $action): void {
                    $this->deliver($context, $action);
                },
                $once,
            );
            $result = [
                'message' => $action['message'] ?? $context->t('gamelink.menu.purchased'),
                'refresh' => true,
            ];
        } catch (ApiException $e) {
            $result = [
                'result' => 'error',
                'message' => match ($e->errorCode) {
                    'insufficient_funds' => $context->t('gamelink.menu.insufficient'),
                    'charge_disabled' => $context->t('gamelink.menu.charge_disabled'),
                    default => $e->getMessage(),
                },
            ];
        }

        return $result;
    }

    /**
     * Queue the action's commands (`commands`: raw strings) and structured actions
     * (`action` + `args`, or `actions`: list of those) for this player.
     *
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function deliver(MenuContext $context, array $action): array
    {
        $online = (bool) ( $action['require_online'] ?? true );
        $source = mb_substr((string) ( $action['source'] ?? 'menu' ), 0, 64);
        $common = [
            'source' => $source,
            'player' => $context->identity,
            'playerName' => $context->name,
            'requireOnline' => $online,
            'playerId' => null,
        ];

        foreach ((array) ( $action['commands'] ?? [] ) as $command) {
            $this->queue->enqueueCommand($context->server->id, (string) $command, ...$common);
        }

        $actions = (array) ( $action['actions'] ?? [] );
        if (isset($action['action'])) {
            $actions[] = ['action' => $action['action'], 'args' => $action['args'] ?? []];
        }

        foreach ($actions as $one) {
            $this->queue->enqueueAction(
                $context->server->id,
                (string) ( $one['action'] ?? '' ),
                (array) ( $one['args'] ?? [] ),
                ...$common,
            );
        }

        return [];
    }

    /**
     * Drop unknown types and duplicate ids; give empty pages a placeholder line.
     *
     * @param array<string, mixed> $node
     * @param array<array-key, true> $seen
     * @return array<string, mixed>|null
     */
    private static function finish(array $node, array &$seen, MenuContext $context): ?array
    {
        if (!in_array($node['type'] ?? null, self::TYPES, true)) {
            return null;
        }

        // Overrides are keyed by id, so ids must be stable and unique.
        if (isset($seen[$node['id']]) || !preg_match(self::ID_PATTERN, $node['id'])) {
            logs()->warning('gamelink.menu.bad_item_id', ['id' => mb_substr($node['id'], 0, 140)]);

            return null;
        }

        $seen[$node['id']] = true;
        $node['_owner'] ??= -1;

        if ($node['type'] === 'page') {
            $children = [];
            foreach ((array) ( $node['items'] ?? [] ) as $child) {
                if (is_array($child) && is_string($child['id'] ?? null)) {
                    $child = self::finish($child, $seen, $context);
                    if ($child !== null) {
                        $children[] = $child;
                    }
                }
            }
            $node['items'] = $children !== []
                ? $children
                : [[
                    'id' => $node['id'] . '.empty',
                    'type' => 'info',
                    'label' => $context->t('gamelink.menu.empty'),
                    '_owner' => -1,
                ]];
        }

        return $node;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function tag(array $item, int $owner, string $source): array
    {
        $item['_owner'] = $owner;
        $item['_source'] = $source;
        if (isset($item['items']) && is_array($item['items'])) {
            $item['items'] = array_map(static fn(mixed $child): mixed => is_array($child)
                ? self::tag($child, $owner, $source)
                : $child, $item['items']);
        }

        return $item;
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $item
     */
    private static function attach(array &$node, string $parentId, array $item): bool
    {
        if (( $node['type'] ?? null ) !== 'page') {
            return false;
        }

        if ($node['id'] === $parentId) {
            $node['items'][] = $item;

            return true;
        }

        foreach ($node['items'] as &$child) {
            if (is_array($child) && self::attach($child, $parentId, $item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $node
     * @return array<string, mixed>|null
     */
    private static function find(array $node, string $id): ?array
    {
        if ($node['id'] === $id) {
            return $node;
        }

        foreach ((array) ( $node['items'] ?? [] ) as $child) {
            if (is_array($child) && ( $found = self::find($child, $id) ) !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function result(array $raw): array
    {
        $result = in_array($raw['result'] ?? 'ok', ['ok', 'error', 'confirm'], true) ? $raw['result'] ?? 'ok' : 'ok';

        return [
            'result' => $result,
            'message' => isset($raw['message']) ? (string) $raw['message'] : null,
            'notify' => is_array($raw['notify'] ?? null) ? $raw['notify'] : null,
            'refresh' => (bool) ( $raw['refresh'] ?? false ),
            'open_url' => is_array($raw['open_url'] ?? null) ? $raw['open_url'] : null,
            'confirm' => is_array($raw['confirm'] ?? null) ? $raw['confirm'] : null,
        ];
    }
}
