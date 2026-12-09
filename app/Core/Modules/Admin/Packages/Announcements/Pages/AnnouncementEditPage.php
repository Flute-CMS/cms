<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Pages;

use Flute\Admin\Packages\Announcements\Support\AnnouncementActions;
use Flute\Admin\Packages\Announcements\Support\AnnouncementForm;
use Flute\Admin\Packages\Announcements\Support\AnnouncementPreview;
use Flute\Admin\Packages\Announcements\Support\AnnouncementSaver;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationBroadcastPage;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementRules;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;

/**
 * One announcement (/admin/announcements/{id} or /new): the form beside a live preview, saved from the shared bar.
 */
final class AnnouncementEditPage extends Page
{
    private const HEAD = 'announcement-header';

    public function title(): ?string
    {
        return 'admin-announcements.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.announcements.view';
    }

    public function schema(PageContext $ctx): Schema
    {
        $isNew = $ctx->routeParam('id') === null;
        $a = $isNew ? self::blank() : AnnouncementActions::find($ctx);
        $back = ['label' => 'admin-announcements.back', 'href' => (string) url('/admin/announcements')];

        if ($a === null) {
            return Schema::make([
                Component::make('page-header', self::HEAD)->props([
                    'title' => 'admin-announcements.messages.not_found',
                    'back' => $back,
                ]),
            ]);
        }

        $state = AnnouncementRules::stateOf($a);
        $name = trim(transValue($a->title)) ?: mb_strimwidth(trim(transValue($a->text)), 0, 60, '…');
        $canWrite = $ctx->can('admin.announcements');

        $actions = [];
        if (!$isNew && $canWrite) {
            $actions[] = Component::make('button', 'announcement-duplicate')->props([
                'label' => 'admin-announcements.buttons.duplicate',
                'variant' => 'ghost',
                'action' => 'duplicateAnnouncement',
                'rowId' => $a->id,
            ]);
            if (in_array($state, ['live', 'scheduled'], true)) {
                $actions[] = Component::make('button', 'announcement-end')->props([
                    'label' => 'admin-announcements.buttons.end',
                    'variant' => 'secondary',
                    'action' => 'endAnnouncement',
                    'rowId' => $a->id,
                    'confirm' => 'admin-announcements.confirms.end',
                ]);
            }
            $actions[] = Component::make('button', 'announcement-delete')->props([
                'label' => 'admin-announcements.buttons.delete',
                'variant' => 'danger-ghost',
                'icon' => 'sl.linear.trash-bin-minimalistic',
                'action' => 'deleteAnnouncement',
                'rowId' => $a->id,
                'confirm' => 'admin-announcements.confirms.delete',
            ]);
        }

        if (!$isNew && in_array($state, ['live', 'scheduled'], true) && $ctx->can('admin.notifications')) {
            array_unshift($actions, Component::make('button', 'announcement-broadcast')->props([
                'label' => 'admin-announcements.buttons.broadcast',
                'variant' => 'secondary',
                'action' => 'broadcastAnnouncement',
                'rowId' => $a->id,
            ]));
        }

        $action = $isNew ? '/admin/announcements/new' : '/admin/announcements/' . $a->id;
        $form = AnnouncementForm::make($a, (string) url($action . '?_action=saveAnnouncement'), $isNew);
        if ($isNew && $canWrite) {
            $form->child(self::createButtons());
        }

        return Schema::make([
            Component::make('page-header', self::HEAD)
                ->props([
                    'title' => $isNew ? __('admin-announcements.new') : ( $name ?: __('admin-announcements.untitled') ),
                    'back' => $back,
                    'status' => $isNew
                        ? null
                        : [
                            'label' => __('admin-announcements.state.' . $state),
                            'tone' => ['live' => 'success', 'scheduled' => 'warning'][$state] ?? 'default',
                        ],
                ])
                ->children($actions),
            Component::make('split', 'announcement-body')
                ->props(['side' => 'lg', 'sticky' => true])
                ->children([
                    $form,
                    AnnouncementPreview::component($a),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = AnnouncementActions::register(new ActionRegistry(), []);

        $registry->register(ActionDescriptor::make('broadcastAnnouncement')
            ->authorize('admin.notifications')
            ->handler(static function (PageContext $c): ActionResult {
                $a = AnnouncementActions::find($c);
                if ($a === null) {
                    return ActionResult::make()->toast(__('admin-announcements.messages.not_found'), 'error');
                }

                $content = trim(strip_tags(transValue($a->text)));
                $url = BroadcastDraft::normalizeUrl($a->buttonUrl);
                BroadcastDraft::clear();
                BroadcastDraft::merge([
                    'title' => trim(transValue($a->title)) ?: mb_strimwidth($content, 0, 60, '…'),
                    'content' => $content,
                    'url' => is_string($url) ? $url : null,
                ]);

                return ActionResult::make()->location(NotificationBroadcastPage::url('audience'));
            }));

        return $registry->register(ActionDescriptor::make('saveAnnouncement')
            ->authorize('admin.announcements')
            ->handler(static function (PageContext $c): ActionResult {
                $isNew = $c->routeParam('id') === null;
                $a = $isNew ? self::blank() : AnnouncementActions::find($c);
                if ($a === null) {
                    return ActionResult::make()->toast(__('admin-announcements.messages.not_found'), 'error');
                }

                $errors = AnnouncementSaver::fill($a, $c->all());
                if ($errors !== []) {
                    return ActionResult::make()->validationErrors($errors);
                }

                $a->saveOrFail();
                AnnouncementService::forget();

                if ($isNew) {
                    $created = match (AnnouncementRules::stateOf($a)) {
                        'live' => 'created_live',
                        'draft' => 'created_draft',
                        default => 'created',
                    };

                    return ActionResult::make()
                        ->markClean(AnnouncementForm::ID)
                        ->toast(__('admin-announcements.messages.' . $created), 'success')
                        ->location((string) url('/admin/announcements/' . $a->id));
                }

                return ActionResult::make()
                    ->markClean(AnnouncementForm::ID)
                    ->toast(__('admin-announcements.messages.saved'), 'success')
                    ->reload(self::HEAD);
            }));
    }

    /** A new record has nothing to save until edited, so the form ends with its own submit: each button sets the publish state. */
    private static function createButtons(): Component
    {
        $button = static fn(string $label, string $variant, string $published): Component => Component::make(
            'button',
            'announcement-' . $label,
        )->props([
            'label' => 'admin-announcements.buttons.' . $label,
            'type' => 'submit',
            'variant' => $variant,
            'name' => 'published',
            'value' => $published,
        ]);

        return Component::make('stack', 'announcement-create')
            ->props(['direction' => 'horizontal', 'gap' => 'sm'])
            ->children([$button('publish', 'primary', '1'), $button('save_draft', 'secondary', '0')]);
    }

    private static function blank(): Announcement
    {
        $a = new Announcement();
        $a->status = 'draft';

        return $a;
    }
}
