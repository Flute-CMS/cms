<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiKey\Surfaces;

use Flute\Admin\Packages\ApiKey\Handlers\UpdateApiKeyAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\ApiKey;

/** Edit-key drawer surface; IDOR-gated by SurfaceController before render and re-authorized on update. */
final class ApiKeyEditSurface implements AdminSurface
{
    public const ID = 'apikey.edit';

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
            ActionDescriptor::make('update')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? ApiKey::findByPK($id)
                        : null,
                    'api_keys.update',
                    'admin.boss',
                )
                ->handler(UpdateApiKeyAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? ApiKey::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        return 'api_keys.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.boss';
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');
        $apiKey = $id > 0 ? ApiKey::findByPK($id) : null;
        if ($apiKey === null) {
            return null;
        }

        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=update&id=' . $apiKey->id);

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-apikey.title.edit'),
            'icon' => 'sl.linear.key',
        ]);

        $form = ApiKeyFormBuilder::build($apiKey, $action);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
