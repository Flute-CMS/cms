<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Surfaces;

use Flute\Admin\Packages\ApiKey\Handlers\SaveApiKeyAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/**
 * Create-key drawer body (lazy admin surface).
 *
 * No record gate: it mints a new key; the page-level authorize() (admin.boss) guards it, and create is the only action.
 */
final class ApiKeyCreateSurface implements AdminSurface
{
    public const ID = 'apikey.create';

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
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('save')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(SaveApiKeyAction::class),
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
        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=save');

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-apikey.title.create'),
            'icon' => 'sl.linear.key',
        ]);

        $form = ApiKeyFormBuilder::build(null, $action);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
