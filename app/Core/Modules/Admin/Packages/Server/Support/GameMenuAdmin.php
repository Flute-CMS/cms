<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use DateTimeImmutable;
use Flute\Admin\Packages\Server\Surfaces\GameMenuItemSurface;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\GameLink\Menu\LinkMenuService;
use Flute\Core\Api\GameLink\Menu\MenuContext;
use Flute\Core\Api\GameLink\Menu\MenuOverrides;
use Flute\Core\Database\Entities\LinkMenuOverride;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Localization\Languages;
use Flute\Core\Players\Values\IdentityRef;
use Throwable;

/**
 * Scope resolution and mutations for the game menu screen; scope is the server input (empty = every server).
 */
final class GameMenuAdmin
{
    public const TREE_ID = 'game-menu-tree';
    public const PREVIEW_ID = 'game-menu-preview';

    public static function scope(PageContext $ctx): ?Server
    {
        $id = (int) $ctx->input('server', 0);

        return $id > 0 ? Server::findByPK($id) : null;
    }

    public static function locale(PageContext $ctx): string
    {
        $locale = (string) $ctx->input('locale', app()->getLang());

        return in_array($locale, Languages::all(), true) ? $locale : app()->getLang();
    }

    /** @param array<string, mixed> $renderer */
    public static function context(?Server $server, string $locale, array $renderer = []): MenuContext
    {
        if ($server === null) {
            $server = new Server();
            $server->id = 0;
            $server->mod = (string) Server::findOne(['enabled' => true])?->mod;
        }

        $minecraft = strtolower($server->mod) === 'minecraft';

        return new MenuContext(
            $server,
            new IdentityRef(
                $minecraft ? PlayerIdentity::TYPE_MINECRAFT : PlayerIdentity::TYPE_STEAM,
                $minecraft ? '00000000-0000-0000-0000-000000000000' : '76561197960265729',
            ),
            null,
            'Player',
            $locale,
            strtolower($server->mod),
            $renderer,
        );
    }

    /** The item's label as players see it (never its internal id), or null. */
    public static function label(?Server $server, string $locale, string $itemId): ?string
    {
        $find = static function (array $items) use (&$find, $itemId): ?string {
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                if ((string) ( $item['id'] ?? '' ) === $itemId) {
                    return (string) ( $item['label'] ?? $item['title'] ?? $item['text'] ?? '' ) ?: null;
                }
                $found = $find((array) ( $item['items'] ?? [] ));
                if ($found !== null) {
                    return $found;
                }
            }

            return null;
        };

        try {
            $tree = app(LinkMenuService::class)->tree(self::context($server, $locale), withHidden: true);
        } catch (Throwable) {
            return null;
        }

        return $find((array) ( $tree['items'] ?? [] ));
    }

    /** The item form's hide switch: the row's own flag, else what it follows (the global row on a server scope). */
    public static function hiddenSwitch(?LinkMenuOverride $row, string $itemId, ?int $scope): bool
    {
        if ($row?->hidden !== null) {
            return $row->hidden;
        }

        return (
            $scope !== null
            && ( LinkMenuOverride::findOne(['item_id' => $itemId, 'server_id' => null])->hidden ?? false )
        );
    }

    public function saveOrder(PageContext $ctx): ActionResult
    {
        if (( $gone = $this->scopeGone($ctx) ) !== null) {
            return $gone;
        }

        $tree = json_decode((string) $ctx->input('sortable', ''), true);
        if (!is_array($tree)) {
            return ActionResult::make()->toast(__('admin-server.menu.messages.invalid'), 'error');
        }

        app(MenuOverrides::class)->saveOrder(self::scope($ctx)?->id, $tree);
        $this->audit('admin.gamelink.menu_order', $ctx);

        return ActionResult::make()
            ->toast(__('admin-server.menu.messages.saved'), 'success')
            ->reload(self::PREVIEW_ID, $this->params($ctx))
            ->withDedicatedAudit();
    }

    public function toggle(PageContext $ctx): ActionResult
    {
        if (( $gone = $this->scopeGone($ctx) ) !== null) {
            return $gone;
        }

        $itemId = $this->itemId($ctx);
        if ($itemId === null) {
            return ActionResult::make()->toast(__('admin-server.menu.messages.invalid'), 'error');
        }

        $scope = self::scope($ctx)?->id;
        $current = app(MenuOverrides::class)->for($scope)[$itemId] ?? null;
        $hidden = !( $current instanceof LinkMenuOverride && MenuOverrides::isHidden($current) );
        app(MenuOverrides::class)->save($itemId, $scope, ['hidden' => $hidden, 'hidden_until' => null]);
        $this->audit('admin.gamelink.menu_item', $ctx, ['item' => $itemId, 'hidden' => $hidden]);

        return $this->refreshed($ctx, $hidden ? 'hidden' : 'shown');
    }

    public function open(PageContext $ctx): ActionResult
    {
        $itemId = $this->itemId($ctx);
        if ($itemId === null) {
            return ActionResult::make()->toast(__('admin-server.menu.messages.invalid'), 'error');
        }

        return ActionResult::make()->openSurface(GameMenuItemSurface::ID, [
            'type' => 'modal',
            'url' => (string) url('/admin/ui/surface?' . http_build_query([
                '_surface' => GameMenuItemSurface::ID,
                'id' => $itemId,
            ] + $this->params($ctx))),
        ]);
    }

    public function saveItem(PageContext $ctx): ActionResult
    {
        if (( $gone = $this->scopeGone($ctx) ) !== null) {
            return $gone;
        }

        $itemId = $this->itemId($ctx);
        if ($itemId === null) {
            return ActionResult::make()->toast(__('admin-server.menu.messages.invalid'), 'error');
        }

        $until = trim((string) $ctx->input('hidden_until', ''));
        try {
            $until = $until === '' ? null : new DateTimeImmutable($until);
        } catch (Throwable) {
            return ActionResult::make()->validationErrors([
                'hidden_until' => __('admin-server.menu.messages.bad_date'),
            ]);
        }

        $scope = self::scope($ctx)?->id;
        $values = [
            'hidden_until' => $until,
            'label' => (string) $ctx->input('label', ''),
            'locale' => self::locale($ctx),
        ];
        // An untouched switch keeps following the global row instead of pinning its current value here.
        $hidden = filter_var($ctx->input('hidden', false), FILTER_VALIDATE_BOOLEAN);
        $row = LinkMenuOverride::findOne(['item_id' => $itemId, 'server_id' => $scope]);
        if ($row?->hidden !== null || $hidden !== self::hiddenSwitch($row, $itemId, $scope)) {
            $values['hidden'] = $hidden;
        }
        app(MenuOverrides::class)->save($itemId, $scope, $values);
        $this->audit('admin.gamelink.menu_item', $ctx, ['item' => $itemId]);

        return $this->refreshed($ctx, 'saved')->closeSurface(GameMenuItemSurface::ID);
    }

    public function reset(PageContext $ctx): ActionResult
    {
        if (( $gone = $this->scopeGone($ctx) ) !== null) {
            return $gone;
        }

        // No id resets the whole scope; a malformed one must not fall through to that.
        $itemId = $this->itemId($ctx);
        if ($itemId === null && (string) $ctx->input('id', '') !== '') {
            return ActionResult::make()->toast(__('admin-server.menu.messages.invalid'), 'error');
        }
        app(MenuOverrides::class)->reset($itemId, self::scope($ctx)?->id);
        $this->audit('admin.gamelink.menu_reset', $ctx, ['item' => $itemId]);

        return $this->refreshed($ctx, 'reset')->closeSurface(GameMenuItemSurface::ID);
    }

    public function saveSettings(PageContext $ctx): ActionResult
    {
        if (( $gone = $this->scopeGone($ctx) ) !== null) {
            return $gone;
        }

        $server = self::scope($ctx);
        if ($server !== null) {
            $mode = (string) $ctx->input('mode', '');
            $server->setSettings(array_merge($server->getSettings(), [
                MenuOverrides::SERVER_SETTING => in_array($mode, ['on', 'off'], true) ? $mode : '',
            ]));
            $server->saveOrFail();
        } else {
            config()->set('gamelink.menu_enabled', filter_var(
                $ctx->input('menu_enabled', false),
                FILTER_VALIDATE_BOOLEAN,
            ));
            config()->saveOne('gamelink');
        }

        LinkMenuService::bump();
        $this->audit('admin.gamelink.menu_enabled', $ctx);

        return ActionResult::make()
            ->toast(__('admin-server.menu.messages.saved'), 'success')
            ->markClean('game-menu-settings-form')
            ->withDedicatedAudit();
    }

    /** @return array<string, string> */
    public function params(PageContext $ctx): array
    {
        return array_filter([
            'server' => (string) ( self::scope($ctx)->id ?? '' ),
            'locale' => self::locale($ctx),
            'as' => GameMenuPreview::viewer($ctx),
            'view' => (string) $ctx->input('view', ''),
        ]);
    }

    private function refreshed(PageContext $ctx, string $message): ActionResult
    {
        return ActionResult::make()
            ->toast(__('admin-server.menu.messages.' . $message), 'success')
            ->reload(self::TREE_ID, $this->params($ctx))
            ->reload(self::PREVIEW_ID, $this->params($ctx))
            ->withDedicatedAudit();
    }

    private function scopeGone(PageContext $ctx): ?ActionResult
    {
        return (int) $ctx->input('server', 0) > 0 && self::scope($ctx) === null
            ? ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error')
            : null;
    }

    private function itemId(PageContext $ctx): ?string
    {
        $id = (string) $ctx->input('id', '');

        return preg_match(LinkMenuService::ID_PATTERN, $id) ? $id : null;
    }

    /** @param array<string, mixed> $extra */
    private function audit(string $action, PageContext $ctx, array $extra = []): void
    {
        ( new AdminAuditRecorder() )->record($action, 'server', (string) ( self::scope($ctx)->id ?? 'all' ), $extra);
    }
}
