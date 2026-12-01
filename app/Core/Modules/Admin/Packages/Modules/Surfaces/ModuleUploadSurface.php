<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Surfaces;

use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/**
 * Upload modal for a module or theme. Not record-scoped: only the page-level admin.boss gate applies.
 * The body posts the ZIP to /admin/modules/install (can:admin.boss + csrf + elevated).
 */
final class ModuleUploadSurface implements AdminSurface
{
    public const ID = 'modules.upload';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.boss');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return new ActionRegistry();
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $body = view('admin::ui.cells.module-upload-body')->render();

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-modules.upload.title'),
            'icon' => 'sl.linear.upload',
        ]);

        return AdminUI::renderer()->render(Schema::make([
            $heading,
            Component::make('raw')->props(['html' => $body]),
        ]));
    }
}
