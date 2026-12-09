<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Pages\PageListPage;
use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Studio\Content\EditTarget;

/**
 * The create window (`pages.form` -> `savePage`): a new address becomes a page of the site, written and published
 * here or left for Studio; an address the site already answers gets a title and SEO record.
 */
final class SavePageAction
{
    private const CONFIRM = 'admin.pages.confirm_route';

    public function __invoke(PageContext $ctx): ActionResult
    {
        $title = trim(self::text($ctx->input('title', '')));
        $route = self::route(self::text($ctx->input('route', '')), $title);

        $errors = [];
        if ($route === '') {
            $errors['route'] = __('admin-pages.messages.route_required');
        } elseif (!preg_match('/^\/[a-zA-Z0-9\/_-]*$/', $route)) {
            $errors['route'] = __('admin-pages.messages.invalid_route');
        }
        if ($title === '') {
            $errors['title'] = __('admin-pages.fields.title.label');
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        /** @var AdminPagesService $pages */
        $pages = app(AdminPagesService::class);
        if (Page::findOne(['route' => $route]) !== null) {
            return self::refuse('route_exists');
        }
        if ($pages->isSystemRoute($route)) {
            return self::refuse('route_reserved');
        }

        if (!$pages->routed($route)) {
            return $this->write($ctx, $route, $title);
        }

        // The address already opens a section: the record only retitles it, so the first submit asks and the second one with the same address saves.
        if (session()->get(self::CONFIRM) !== $route) {
            session()->set(self::CONFIRM, $route);

            return ActionResult::make()->fieldWarnings([
                'route' => __('admin-pages.messages.route_routed', ['route' => $route]),
            ]);
        }
        session()->remove(self::CONFIRM);

        return $this->describe($pages, $route, $title);
    }

    private function describe(AdminPagesService $pages, string $route, string $title): ActionResult
    {
        $page = $pages->savePage(null, ['route' => $route, 'title' => $title]);
        ( new ContentAuditRecorder() )->page('admin.page.created', $page);

        return ActionResult::make()
            ->toast(__('admin-pages.messages.settings_created'))
            ->closeSurface('page-surface')
            ->reload('pages-table')
            ->openSurface('page-surface', [
                'type' => 'modal',
                'url' => '/admin/ui/surface?_surface=pages.form&id=' . $page->id,
            ])
            ->withDedicatedAudit();
    }

    private function write(PageContext $ctx, string $route, string $title): ActionResult
    {
        if (!$ctx->can(EditTarget::PERMISSION)) {
            return ActionResult::make()->toast(__('admin-pages.messages.no_studio_access'), 'error');
        }

        $slug = strtolower(ltrim($route, '/'));
        if (preg_match(SitePages::SLUG, $slug) !== 1) {
            return self::refuse('route_one_word');
        }

        /** @var SitePages $creator */
        $creator = app(SitePages::class);
        if ($creator->taken($slug)) {
            return self::refuse('route_exists');
        }

        $html = trim(self::text($ctx->input('content', '')));
        if (trim(strip_tags($html)) === '' && !str_contains($html, '<img')) {
            $html = '';
        }

        try {
            $page = $creator->create($title, $slug, $html);
        } catch (SectionDocumentException) {
            return ActionResult::make()->validationErrors([
                'content' => __('admin-pages.messages.content_refused'),
            ]);
        }

        if ((bool) $ctx->input('in_menu', false) && $ctx->can('admin')) {
            $creator->addToMenu($title, $slug);
        }

        ( new ContentAuditRecorder() )->sitePage('admin.page.created', $page);
        $studio = PageListPage::studioUrl('/' . $slug);

        if ($html === '') {
            return ActionResult::make()->redirect($studio)->withDedicatedAudit();
        }

        return ActionResult::make()
            ->toastWithActions(__('admin-pages.messages.page_published'), [
                ['label' => __('admin-pages.buttons.open'), 'href' => (string) url('/' . $slug)],
                ['label' => __('admin-pages.buttons.design'), 'href' => $studio],
            ])
            ->closeSurface('page-surface')
            ->reload('pages-table')
            ->withDedicatedAudit();
    }

    private static function refuse(string $message): ActionResult
    {
        return ActionResult::make()->validationErrors(['route' => __('admin-pages.messages.' . $message)]);
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /** "rules" → "/rules"; nothing typed → the address is made from the title ("Правила" → "/pravila"). */
    private static function route(string $typed, string $title): string
    {
        $route = trim($typed);
        if ($route === '') {
            $latin = function_exists('transliterator_transliterate')
                ? (string) transliterator_transliterate('Russian-Latin/BGN; Any-Latin; Latin-ASCII; Lower()', $title)
                : strtolower($title);
            $route = trim((string) preg_replace('/[^a-z0-9]+/', '-', $latin), '-');
        }

        return AdminPagesService::normalizeRoute($route);
    }
}
