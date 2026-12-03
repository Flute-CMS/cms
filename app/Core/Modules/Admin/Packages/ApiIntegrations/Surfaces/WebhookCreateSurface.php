<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Surfaces;

use Flute\Admin\Packages\ApiIntegrations\Handlers\SaveWebhookAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/** Create-webhook drawer body. No record gate — registers a brand-new subscription; the page-level admin.boss gate guards it. */
final class WebhookCreateSurface implements AdminSurface
{
    public const ID = 'webhook.create';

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
                ->handler(SaveWebhookAction::class),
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
            'title' => __('admin-api-integrations.webhooks.title.create'),
            'icon' => 'sl.linear.link-circle',
        ]);

        $form = WebhookFormBuilder::build(null, $action);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
