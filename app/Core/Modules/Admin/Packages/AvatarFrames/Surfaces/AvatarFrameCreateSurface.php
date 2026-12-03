<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Surfaces;

use Flute\Admin\Packages\AvatarFrames\Handlers\SaveAvatarFrameAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Enums\CosmeticKind;

/** Create-item drawer body, one per cosmetic kind. No record gate — the page-level admin.boss gate guards it. */
final class AvatarFrameCreateSurface implements AdminSurface
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public static function idFor(CosmeticKind $kind): string
    {
        return 'cosmetic.' . $kind->value . '.create';
    }

    public function id(): string
    {
        return self::idFor($this->kind);
    }

    public function authorize(PageContext $context): bool
    {
        return $this->kind->enabled() && $context->can('admin.boss');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('save')->authorize('admin.boss')->handler(new SaveAvatarFrameAction($this->kind)),
        );

        return $registry;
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
        $action = (string) url('/admin/ui/action?_surface=' . $this->id() . '&_action=save');

        $heading = Component::make('page-header', $this->id() . '-header')->props([
            'title' => __('admin-avatar-frames.kinds.' . $this->kind->value . '.create'),
            'icon' => 'sl.linear.crop',
        ]);

        $form = AvatarFrameFormBuilder::build($this->kind, null, $action);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
