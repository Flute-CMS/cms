<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Surfaces;

use Flute\Admin\Packages\Backup\Handlers\CreateBackupAction;
use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/** No IDOR gate needed — backup creation mints a new artifact; authorize() + the single registered action prevent arbitrary mutation. */
final class CreateBackupSurface implements AdminSurface
{
    public const ID = 'backup.create';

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
            ActionDescriptor::make('createBackup')->authorize('admin.boss')->handler(CreateBackupAction::class),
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
        $action = (string) url('/admin/ui/action?_surface=' . self::ID . '&_action=createBackup');

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => __('admin-backup.actions.create'),
            'icon' => 'sl.linear.cloud-download',
        ]);

        $form = BackupFormBuilder::build($action, app(BackupService::class));

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
