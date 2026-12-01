<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Footer\Handlers;

use Flute\Admin\Packages\Footer\Support\BustsFooterCache;
use Flute\Admin\Packages\Footer\Surfaces\FooterItemFormSurface;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Support\UrlSupport;

/**
 * Creates or updates a footer item. Edit checks the per-record write gate (IDOR).
 */
final class SaveFooterItemAction
{
    use BustsFooterCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $icon = trim((string) $ctx->input('icon', ''));
        $rawUrl = trim((string) $ctx->input('url', ''));
        $newTab = (bool) $ctx->input('new_tab', false);

        $id = (int) $ctx->input('id');
        $existing = $id > 0 ? FooterItem::findByPK($id) : null;

        // Only the languages on the form change; the rest of the stored map stays.
        $title = LocaleText::encode(LocaleText::merge($existing->title ?? '', $ctx->input('title', '')));
        if ($title === '') {
            return ActionResult::make()->validationErrors([
                'title' => __('admin-footer.modal.footer_item.fields.title.label'),
            ]);
        }
        if ($rawUrl !== '' && !UrlSupport::isLink($rawUrl)) {
            return ActionResult::make()->validationErrors([
                'url' => __('admin-footer.messages.url_invalid'),
            ]);
        }

        if ($id > 0) {
            $item = $existing;
            if ($item === null) {
                return ActionResult::make()->toast(__('admin-footer.messages.item_not_found'), 'error');
            }

            app(AdminAuthorization::class)->authorizeRecord($item, 'footer.update', 'admin.footer');

            $item->title = $title;
            $item->icon = $icon !== '' ? $icon : null;
            $item->url = $rawUrl !== '' ? $rawUrl : null;
            $item->new_tab = $newTab;
            $item->saveOrFail();

            $auditAction = 'admin.footer_item.updated';
            $message = __('admin-footer.messages.item_updated');
        } else {
            $last = rep(FooterItem::class)->select()->where('parent_id', null)->orderBy('position', 'DESC')->fetchOne();
            $position = $last ? (int) $last->position + 1 : 1;

            $item = new FooterItem();
            $item->title = $title;
            $item->icon = $icon !== '' ? $icon : null;
            $item->url = $rawUrl !== '' ? $rawUrl : null;
            $item->new_tab = $newTab;
            $item->position = $position;

            app(AdminAuthorization::class)->authorizeRecord($item, 'footer.create', 'admin.footer');

            $item->saveOrFail();

            $auditAction = 'admin.footer_item.created';
            $message = __('admin-footer.messages.item_created');
        }

        $this->bustFooterCache();

        ( new ContentAuditRecorder() )->footerItem($auditAction, $item);

        return ActionResult::make()
            ->toast($message, 'success')
            ->closeSurface(FooterItemFormSurface::ID)
            ->reload('footer-items-table')
            ->withDedicatedAudit();
    }
}
