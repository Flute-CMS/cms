<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Navigation\Handlers;

use Flute\Admin\Packages\Navigation\Support\ClearsNavbarCache;
use Flute\Admin\Packages\Navigation\Support\SyncsNavbarRoles;
use Flute\Admin\Packages\Navigation\Surfaces\NavigationFormSurface;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Support\UrlSupport;

/**
 * Creates or updates a navigation item. Edit checks the per-record write gate (IDOR); roles are ceiling-filtered to what the actor may grant.
 */
final class SaveNavigationItemAction
{
    use ClearsNavbarCache;
    use SyncsNavbarRoles;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $audience = (string) $ctx->input('visibility_auth', 'all');
        if (!in_array($audience, ['all', 'guests', 'logged_in'], true)) {
            $audience = 'all';
        }

        $visibility = (string) $ctx->input('visibility', 'all');
        if (!in_array($visibility, ['all', 'desktop', 'mobile'], true)) {
            $visibility = 'all';
        }

        $id = (int) $ctx->input('id');
        $parentId = $this->resolveParentId($ctx, $id);

        if ($id > 0) {
            $item = NavbarItem::findByPK($id);
            if (!$item instanceof NavbarItem) {
                return ActionResult::make()->toast(__('admin-navigation.messages.item_not_found'), 'error');
            }

            // Per-record write gate (IDOR): the id arrives via the form body, so
            // re-authorize before mutating. Falls back to 'admin.navigation'.
            app(AdminAuthorization::class)->authorizeRecord($item, 'navigation.update', 'admin.navigation');

            $auditAction = 'admin.navigation.updated';
            $message = __('admin-navigation.messages.item_updated');
        } else {
            $item = new NavbarItem();
            $item->position = NavbarItem::nextPosition($parentId > 0 ? $parentId : null);
            $auditAction = 'admin.navigation.created';
            $message = __('admin-navigation.messages.item_created');
        }

        // Only the languages on the form change; the rest of the stored map stays.
        $title = LocaleText::encode(LocaleText::merge($item->title ?? '', $ctx->input('title', '')));
        if ($title === '') {
            return ActionResult::make()->validationErrors([
                'title' => __('admin-navigation.modal.item.fields.title.label'),
            ]);
        }

        $description = LocaleText::encode(LocaleText::merge($item->description ?? '', $ctx->input('description', '')));

        $item->title = $title;
        $item->description = $description === '' ? null : $description;
        $item->url = $this->nullableInput($ctx, 'url');
        if ($item->url !== null && !UrlSupport::isLink($item->url)) {
            return ActionResult::make()->validationErrors([
                'url' => __('admin-navigation.messages.url_invalid'),
            ]);
        }
        $item->icon = $this->nullableInput($ctx, 'icon');
        $item->new_tab = (bool) $ctx->input('new_tab', false);
        $item->visibility = $visibility;
        $parent = $parentId > 0 ? NavbarItem::findByPK($parentId) : null;
        $parent = $parent instanceof NavbarItem ? $parent : null;
        if ($id > 0 && $this->widensNavbarAudience($item->parent, self::navbarChain($parent))) {
            return ActionResult::make()->toast(__('admin-navigation.messages.parent_locked'), 'error');
        }
        $item->parent = $parent;

        $item->visibleOnlyForGuests = $audience === 'guests';
        $item->visibleOnlyForLoggedIn = $audience === 'logged_in';

        $item->saveOrFail();

        $this->syncNavbarRoles($item, $ctx->input('roles', []));
        $item->saveOrFail();

        $this->clearNavbarCache();

        ( new ContentAuditRecorder() )->navigation($auditAction, $item);

        return ActionResult::make()
            ->toast($message, 'success')
            ->closeSurface(NavigationFormSurface::ID)
            ->reload('navigation-table')
            ->reload('pages-table')
            ->withDedicatedAudit();
    }

    /**
     * Parent id from the body, sanitised: must be a positive int, must exist, and
     * may be neither the item itself nor one of its descendants (a cycle hides the whole branch).
     */
    private function resolveParentId(PageContext $ctx, int $selfId): int
    {
        $raw = (string) $ctx->input('parent_id', '');
        if ($raw === '' || !ctype_digit($raw)) {
            return 0;
        }

        $parentId = (int) $raw;
        $parent = $parentId > 0 ? NavbarItem::findByPK($parentId) : null;
        if (!$parent instanceof NavbarItem) {
            return 0;
        }

        for ($node = $parent, $depth = 0; $node !== null && $depth < 64; $node = $node->parent, $depth++) {
            if ($selfId > 0 && $node->id === $selfId) {
                return 0;
            }
        }

        return $parentId;
    }

    private function nullableInput(PageContext $ctx, string $key): ?string
    {
        $value = trim((string) $ctx->input($key, ''));

        return $value === '' ? null : $value;
    }
}
