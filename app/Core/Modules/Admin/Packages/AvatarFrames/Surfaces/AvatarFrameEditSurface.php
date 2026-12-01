<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Surfaces;

use Flute\Admin\Packages\AvatarFrames\Handlers\UpdateAvatarFrameAction;
use Flute\Admin\Packages\AvatarFrames\Support\CosmeticAdmin;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Services\CosmeticShopService;

/**
 * Edit-item modal, one per cosmetic kind; IDOR-gated by SurfaceController before render
 * and re-authorized on every action.
 */
final class AvatarFrameEditSurface implements AdminSurface
{
    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    public static function idFor(CosmeticKind $kind): string
    {
        return 'cosmetic.' . $kind->value . '.edit';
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
        $resolver = fn(PageContext $c): ?object => $this->kind->find((int) $c->input('id'));

        $registry->register(
            ActionDescriptor::make('update')
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'avatar_frames.update', 'admin.boss')
                ->handler(new UpdateAvatarFrameAction($this->kind)),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return $this->kind->find((int) $context->input('id'));
    }

    public function recordAbility(): ?string
    {
        return 'avatar_frames.update';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.boss';
    }

    public function render(PageContext $context): ?string
    {
        $item = $this->kind->find((int) $context->input('id'));
        if ($item === null) {
            return null;
        }

        $base = '/admin/ui/action?_surface=' . $this->id() . '&id=' . $item->id . '&_action=';

        $heading = Component::make('page-header', $this->id() . '-header')->props([
            'title' => __('admin-avatar-frames.kinds.' . $this->kind->value . '.edit'),
            'icon' => 'sl.linear.crop',
        ]);

        // Sales live with the item, not as page-wide zero cards.
        $stats = CosmeticShopService::stats($this->kind, [
            (int) $item->id,
        ])[(int) $item->id] ?? ['owners' => 0, 'revenue' => 0.0];
        $facts = Component::make('fact-list', $this->id() . '-facts')->props([
            'columns' => 2,
            'items' => [
                ['label' => 'admin-avatar-frames.fields.owners.label', 'value' => (string) $stats['owners']],
                [
                    'label' => 'admin-avatar-frames.fields.revenue.label',
                    'value' => CosmeticAdmin::money($stats['revenue']),
                ],
            ],
        ]);

        $form = AvatarFrameFormBuilder::build($this->kind, $item, (string) url($base . 'update'));

        return AdminUI::renderer()->render(Schema::make([$heading, $facts, $form]));
    }
}
