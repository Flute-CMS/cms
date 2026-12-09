<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Pages;

use Flute\Admin\Packages\AvatarFrames\Handlers\BulkDeleteAvatarFramesAction;
use Flute\Admin\Packages\AvatarFrames\Handlers\DeleteAvatarFrameAction;
use Flute\Admin\Packages\AvatarFrames\Handlers\OpenCreateAvatarFrameAction;
use Flute\Admin\Packages\AvatarFrames\Handlers\OpenEditAvatarFrameAction;
use Flute\Admin\Packages\AvatarFrames\Handlers\OpenGrantCosmeticAction;
use Flute\Admin\Packages\AvatarFrames\Handlers\ToggleAvatarFrameAction;
use Flute\Admin\Packages\AvatarFrames\Queries\AvatarFrameListQuery;
use Flute\Admin\Packages\AvatarFrames\Support\CosmeticAdmin;
use Flute\Admin\Packages\AvatarFrames\Surfaces\AvatarFrameEditSurface;
use Flute\Admin\Packages\AvatarFrames\Tables\AvatarFrameColumns;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\BulkAction;
use Flute\Admin\UI\Table\RowAction;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Services\CosmeticShopService;
use Flute\Core\Services\NicknameStyleService;

/**
 * One cosmetic catalogue; avatar frames here, the others in subclasses. Page permission is `admin.boss`.
 */
class AvatarFrameListPage extends Page
{
    public function title(): ?string
    {
        return 'admin-avatar-frames.kinds.' . $this->kind()->value . '.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    /** A kind switched off in Settings → Cosmetics closes its screen too, not just the nav item. */
    public function authorize(PageContext $ctx): bool
    {
        return $this->kind()->enabled() && parent::authorize($ctx);
    }

    public function schema(PageContext $ctx): Schema
    {
        $kind = $this->kind();
        $state = TableState::fromQuery(
            $ctx->all(),
            'avatar-frames-table',
            ['name', 'active', 'price', 'createdAt'],
            [],
        );

        $query = new AvatarFrameListQuery($kind);
        $data = $query->paginate($state);
        $missing = $query->missingFiles();
        // Nothing yet: the empty state carries the create button, the header would only repeat it.
        $isEmpty = $data['total'] === 0 && !$state->hasSearch() && array_filter($state->filters()) === [];

        $table = Table::make('avatar-frames-table')
            ->columns(AvatarFrameColumns::columns($kind))
            ->searchable(['name'])
            ->selectable()
            ->state($state)
            ->rows($data['rows'])
            ->total($data['total'])
            ->emptyText(__('admin-avatar-frames.empty'))
            ->prop(
                'emptyHint',
                $kind === CosmeticKind::NickStyle
                    ? 'admin-avatar-frames.empty_hint_nick'
                    : 'admin-avatar-frames.empty_hint',
            )
            ->prop('emptyAction', [
                'label' => 'admin-avatar-frames.kinds.' . $kind->value . '.create',
                'action' => 'openCreateAvatarFrame',
            ])
            ->prop(
                'emptyLink',
                $kind === CosmeticKind::NickStyle
                    ? null
                    : ['label' => 'admin-avatar-frames.empty_packs', 'href' => (string) url('/admin/cosmetic-packs')],
            )
            ->rowActions([
                RowAction::make('openEditAvatarFrame', __('admin-avatar-frames.kinds.' . $kind->value . '.edit'))
                    ->icon('sl.linear.pen')
                    ->color('primary'),
                RowAction::make('openGrantCosmetic', __('admin-avatar-frames.grant.grant.title'))->icon(
                    'sl.linear.gift',
                ),
                RowAction::make('openRevokeCosmetic', __('admin-avatar-frames.grant.revoke.title'))->icon(
                    'sl.linear.undo-left',
                ),
                RowAction::make('toggleAvatarFrame', __('admin-avatar-frames.buttons.toggle'))
                    ->icon('sl.linear.pause')
                    ->color('warning'),
                RowAction::make('deleteAvatarFrame', __('admin-avatar-frames.buttons.delete'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin-avatar-frames.confirms.delete')),
            ])
            ->bulkActions([
                BulkAction::make('bulkDeleteAvatarFrames', __('admin.bulk.delete_selected'))
                    ->icon('sl.linear.trash-bin-trash')
                    ->color('danger')
                    ->confirmText(__('admin.confirms.delete_selected')),
            ])
            ->rowSurface(AvatarFrameEditSurface::idFor($kind))
            ->prop('rowSurfaceType', 'modal');

        // Sales only earn a strip once there are any — zeros are noise.
        $sales = CosmeticShopService::totals($kind);

        $head = [
            Component::make('page-header', 'avatar-frames-header')
                ->props([
                    'title' => 'admin-avatar-frames.kinds.' . $kind->value . '.title',
                    'description' => 'admin-avatar-frames.kinds.' . $kind->value . '.description',
                    'icon' => 'sl.linear.crop',
                    'docs' => 'appearance/cosmetics',
                ])
                ->children(
                    $isEmpty
                        ? []
                        : [Component::make('button', 'avatar-frames-create')->props([
                            'label' => 'admin-avatar-frames.kinds.' . $kind->value . '.create',
                            'icon' => 'sl.linear.add-circle',
                            'variant' => 'primary',
                            'action' => 'openCreateAvatarFrame',
                        ])],
                ),
            CosmeticAdmin::tabs(),
        ];

        if ($sales['sales'] > 0) {
            $head[] = Component::make('stats-strip', 'avatar-frames-stats')->props([
                'items' => [
                    ['label' => 'admin-avatar-frames.stats.sales', 'value' => (string) $sales['sales']],
                    [
                        'label' => 'admin-avatar-frames.stats.revenue',
                        'value' => CosmeticAdmin::money($sales['revenue']),
                    ],
                ],
            ]);
        }

        if ($missing > 0) {
            $head[] = Component::make('alert', 'avatar-frames-missing')
                ->props([
                    'variant' => 'warning',
                    'text' => __('admin-avatar-frames.missing.text', [':count' => $missing]),
                ])
                ->child(Component::make('button', 'avatar-frames-missing-packs')->props([
                    'label' => 'admin-avatar-frames.missing.action',
                    'variant' => 'secondary',
                    'href' => (string) url('/admin/cosmetic-packs'),
                ]));
        } elseif (
            $kind->query()->where('active', true)->where('price', '>', 0)->count() > 0
            && !SetupChecklist::paymentsReady()
        ) {
            $head[] = Component::make('alert', 'avatar-frames-unpaid')
                ->props([
                    'variant' => 'warning',
                    'title' => 'admin-avatar-frames.unpaid.title',
                    'text' => 'admin-avatar-frames.unpaid.text',
                ])
                ->children(
                    $ctx->can('admin.payments')
                        ? [Component::make('button', 'avatar-frames-unpaid-action')->props([
                            'label' => 'admin-avatar-frames.unpaid.action',
                            'variant' => 'secondary',
                            'href' => (string) url('/admin/payment/gateways/add'),
                        ])]
                        : [],
                );
        }

        if ($kind === CosmeticKind::NickStyle) {
            $head[] = Component::make('raw', 'nick-style-assets')->props([
                'html' => view('admin-avatar-frames::nick-assets', [
                    'sheet' => NicknameStyleService::stylesheetUrl(),
                ])->render(),
            ]);
        }

        return Schema::make([...$head, $table]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $kind = $this->kind();
        $registry = new ActionRegistry();
        $resolver = static fn(PageContext $c): ?object => $kind->find((int) $c->input('id'));

        $registry->register(
            ActionDescriptor::make('openCreateAvatarFrame')
                ->authorize('admin.boss')
                ->handler(new OpenCreateAvatarFrameAction($kind)),
        );

        $registry->register(
            ActionDescriptor::make('openEditAvatarFrame')
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'avatar_frames.update', 'admin.boss')
                ->handler(new OpenEditAvatarFrameAction($kind)),
        );

        foreach (['openGrantCosmetic' => 'grant', 'openRevokeCosmetic' => 'revoke'] as $action => $op) {
            $registry->register(
                ActionDescriptor::make($action)
                    ->authorize('admin.boss')
                    ->authorizeRecord($resolver, 'avatar_frames.update', 'admin.boss')
                    ->handler(new OpenGrantCosmeticAction($kind, $op)),
            );
        }

        $registry->register(
            ActionDescriptor::make('toggleAvatarFrame')
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'avatar_frames.update', 'admin.boss')
                ->handler(new ToggleAvatarFrameAction($kind)),
        );

        $registry->register(
            ActionDescriptor::make('deleteAvatarFrame')
                ->authorize('admin.boss')
                ->authorizeRecord($resolver, 'avatar_frames.delete', 'admin.boss')
                ->handler(new DeleteAvatarFrameAction($kind)),
        );

        $registry->register(
            ActionDescriptor::make('bulkDeleteAvatarFrames')
                ->authorize('admin.boss')
                ->handler(new BulkDeleteAvatarFramesAction($kind)),
        );

        return $registry;
    }

    protected function kind(): CosmeticKind
    {
        return CosmeticKind::Frame;
    }
}
