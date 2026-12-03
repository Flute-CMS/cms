<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Pages\Surfaces;

use Flute\Admin\Packages\Pages\Handlers\SavePageAction;
use Flute\Admin\Packages\Pages\Handlers\UpdatePageAction;
use Flute\Admin\Packages\Pages\Handlers\UpdatePagePermissionsAction;
use Flute\Admin\Packages\Pages\Support\PageFormFactory;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Page;

/**
 * Host for the page settings modal (`pages.form`); with no id it renders the create form. The read gate sits in render(), so create is not 404'd.
 */
final class PageFormSurface implements AdminSurface
{
    public function id(): string
    {
        return 'pages.form';
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.pages');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('savePage')->authorize('admin.pages')->handler(SavePageAction::class),
        );

        $registry->register(
            ActionDescriptor::make('updatePage')
                ->authorize('admin.pages')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Page::findByPK($id)
                        : null,
                    'pages.update',
                    'admin.pages',
                )
                ->handler(UpdatePageAction::class),
        );

        $registry->register(
            ActionDescriptor::make('updatePermissions')
                ->authorize('admin.pages')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Page::findByPK($id)
                        : null,
                    'pages.update',
                    'admin.pages',
                )
                ->handler(UpdatePagePermissionsAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?Page
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Page::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        // Null on purpose: an ability would 404 the create flow, which has no record.
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.pages';
    }

    public function render(PageContext $context): ?string
    {
        $page = $this->resolveRecord($context);

        if ($page !== null) {
            // Edit read-gate (IDOR): policy where present, else admin.pages.
            app(AdminAuthorization::class)->authorizeRecord($page, 'pages.update', 'admin.pages');
        }

        $isEdit = $page !== null;

        $heading = Component::make('page-header', 'pages-form-header')->props([
            'title' => $isEdit ? __('admin-pages.title.edit') : __('admin-pages.title.create'),
            'icon' => 'sl.linear.file-text',
        ]);

        $factory = new PageFormFactory();
        $body = $page !== null ? $factory->build($page) : [$factory->createForm($context->can('admin'))];

        return AdminUI::renderer()->render(Schema::make(array_merge([$heading], $body)));
    }
}
