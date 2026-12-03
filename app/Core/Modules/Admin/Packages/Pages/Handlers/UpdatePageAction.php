<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Handlers;

use Flute\Admin\Packages\Pages\Services\AdminPagesService;
use Flute\Admin\Packages\Pages\Support\PageFormFactory;
use Flute\Admin\Packages\Pages\Support\PageWriter;
use Flute\Admin\Packages\Redirects\Surfaces\RedirectFormSurface;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Localization\LocaleText;

/**
 * Update an existing page's settings (address, title, SEO, access) (`pages.form` -> `updatePage`).
 * The per-record update gate is enforced by the surface actions registry before this runs.
 */
final class UpdatePageAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $page = $id > 0 ? Page::findByPK($id) : null;

        if (!$page instanceof Page) {
            return ActionResult::make()->toast(__('admin-pages.messages.page_not_found'), 'error');
        }

        $route = AdminPagesService::normalizeRoute((string) $ctx->input('route', ''));
        // Only the languages on the form change; the rest of the stored map stays.
        $title = LocaleText::encode(LocaleText::merge($page->title, $ctx->input('title', '')));

        $errors = [];
        if ($route === '') {
            $errors['route'] = __('admin-pages.fields.route.label');
        } elseif (!preg_match('/^\/[a-zA-Z0-9\/_-]*$/', $route)) {
            $errors['route'] = __('admin-pages.messages.invalid_route');
        }
        if ($title === '') {
            $errors['title'] = __('admin-pages.fields.title.label');
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $clash = Page::findOne(['route' => $route]);
        if ($clash !== null && $clash->id !== $page->id) {
            return ActionResult::make()->validationErrors([
                'route' => __('admin-pages.messages.route_exists'),
            ]);
        }
        if ($route !== $page->route && app(AdminPagesService::class)->isSystemRoute($route)) {
            return ActionResult::make()->validationErrors(['route' => __('admin-pages.messages.route_reserved')]);
        }

        $oldRoute = (string) $page->route;

        app(AdminPagesService::class)->savePage($page, [
            'route' => $route,
            'title' => $title,
            'description' => $this->nullableString(LocaleText::encode(LocaleText::merge(
                $page->description,
                $ctx->input('description', ''),
            ))),
            'keywords' => implode(', ', PageFormFactory::keywordList($ctx->input('keywords'))) ?: null,
            'robots' => $this->nullableString($ctx->input('robots')),
            'og_image' => $this->nullableString($ctx->input('og_image')),
        ]);

        ( new PageWriter() )->applyAccess(
            $page,
            $ctx->input('visibleOnlyForLoggedIn', false),
            $ctx->input('visibleOnlyForGuests', false),
            $ctx->input('permissions', []),
        );

        ( new ContentAuditRecorder() )->page('admin.page.updated', $page);

        $result = ActionResult::make()->closeSurface('page-surface')->reload('pages-table')->withDedicatedAudit();

        // Old links now answer 404: offer the redirect form already filled in.
        if (
            $oldRoute !== ''
            && $oldRoute !== $route
            && $ctx->can('admin.redirects')
            && Redirect::findOne(['fromUrl' => $oldRoute]) === null
        ) {
            return $result->toast(
                __('admin-pages.messages.route_changed'),
                'success',
            )->openSurface(RedirectFormSurface::ID, [
                'type' => 'modal',
                'from_url' => $oldRoute,
                'to_url' => $route,
            ]);
        }

        return $result->toastWithAction(__('admin-pages.messages.page_updated'), __('def.open'), (string) url($route));
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }
}
