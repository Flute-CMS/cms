<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\PageBlock;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Fail-soft audit helper for admin content mutations (pages, redirects, etc.).
 */
final class ContentAuditRecorder
{
    public function __construct(
        private readonly AdminAuditRecorder $audit = new AdminAuditRecorder(),
    ) {
    }

    public function page(string $action, Page $page, array $extra = []): void
    {
        $this->audit->record($action, 'page', $page->id, [
            'route' => $page->route,
            'title' => transValue($page->title),
        ] + $extra);
    }

    public function sitePage(string $action, SectionPage $page): void
    {
        $slug = $page->slug ?? $page->draft['meta']['slug'] ?? null;
        $this->audit->record($action, 'page', $page->id, [
            'route' => is_string($slug) ? '/' . $slug : '',
            'title' => $page->name,
            'studio' => true,
        ]);
    }

    public function pageBlock(string $action, PageBlock $block, array $extra = []): void
    {
        $this->audit->record($action, 'page_block', $block->id, [
            'page_id' => $block->page->id ?? null,
            'widget' => $block->widget ?? null,
        ] + $extra);
    }

    public function redirect(string $action, Redirect $redirect, array $extra = []): void
    {
        $this->audit->record($action, 'redirect', $redirect->id, [
            'from' => $redirect->fromUrl,
            'to' => $redirect->toUrl,
        ] + $extra);
    }

    public function navigation(string $action, NavbarItem $item, array $extra = []): void
    {
        $this->audit->record($action, 'navigation', $item->id, [
            'title' => transValue($item->title),
            'url' => $item->url,
        ] + $extra);
    }

    public function currency(string $action, Currency $currency, array $extra = []): void
    {
        $this->audit->record($action, 'currency', $currency->id, [
            'code' => $currency->code,
            'auto_rate' => $currency->auto_rate,
        ] + $extra);
    }

    public function social(string $action, SocialNetwork $social, array $extra = []): void
    {
        $this->audit->record($action, 'social', $social->id, [
            'key' => $social->key,
            'enabled' => $social->enabled ?? null,
        ] + $extra);
    }

    public function notificationTemplate(string $action, NotificationTemplate $template, array $extra = []): void
    {
        $this->audit->record($action, 'notification_template', $template->id, [
            'key' => $template->key,
            'module' => $template->module,
            'enabled' => $template->is_enabled,
        ] + $extra);
    }

    public function footerItem(string $action, FooterItem $item, array $extra = []): void
    {
        $this->audit->record($action, 'footer_item', $item->id, [
            'title' => transValue($item->title ?? null),
            'url' => $item->url ?? null,
        ] + $extra);
    }

    public function footerSocial(string $action, FooterSocial $social, array $extra = []): void
    {
        $this->audit->record($action, 'footer_social', $social->id, [
            'name' => transValue($social->name),
            'url' => $social->url,
        ] + $extra);
    }

    public function logCleared(string $filename): void
    {
        $this->audit->record('admin.log.cleared', 'log', $filename, ['file' => $filename]);
    }

    public function redirectsCacheCleared(): void
    {
        $this->audit->record('admin.redirects.cache_cleared', 'redirect', null);
    }

    /**
     * @param array<string,mixed> $extra
     */
    public function broadcastSent(array $extra = []): void
    {
        $this->audit->record('admin.notification.broadcast_sent', 'notification', null, $extra);
    }

    /**
     * @param array<string,mixed> $extra
     */
    public function currencyRatesUpdated(array $extra = []): void
    {
        $this->audit->record('admin.currency.rates_updated', 'currency', null, $extra);
    }

    /**
     * @param list<int> $itemIds
     */
    public function navigationReordered(array $itemIds): void
    {
        $this->audit->record('admin.navigation.reordered', 'navigation', null, ['ids' => $itemIds]);
    }

    /**
     * @param list<int> $itemIds
     */
    public function footerReordered(array $itemIds): void
    {
        $this->audit->record('admin.footer.reordered', 'footer_item', null, ['ids' => $itemIds]);
    }
}
