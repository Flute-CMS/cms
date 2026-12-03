<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Pages;

use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Update\Services\UpdateService;

/**
 * Release notes of one pending update (`/admin/update/{id}`); apply is the update center's descriptor, which owns the lock and audit.
 */
final class UpdateNotesPage extends Page
{
    /** Header and body are both reloaded after an action: the page header must stay a direct page child. */
    public const HEAD = 'update-notes-header';

    public const VIEW = 'update-notes';

    public function title(): ?string
    {
        return 'admin-update.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    public static function url(string $id): string
    {
        return (string) url('/admin/update/' . rawurlencode($id));
    }

    public function schema(PageContext $ctx): Schema
    {
        $id = substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', (string) $ctx->routeParam('id', '')) ?? '', 0, 128);

        $service = app(UpdateService::class);
        $service->setChannel((string) config('app.update_channel', 'stable'));
        $row = $id !== '' ? ( new UpdateListQuery($service) )->find($id) : null;

        if ($row === null) {
            return Schema::make([
                $this->header('admin-update.title', null),
                Component::make('stack', self::VIEW)->children([
                    Component::make('empty-state', 'update-notes-missing')->props([
                        'icon' => 'sl.linear.check-circle',
                        'title' => 'admin-update.notes.none_title',
                        'description' => 'admin-update.notes.none_text',
                    ]),
                ]),
            ]);
        }

        $available = trim((string) ( $row['available'] ?? '' ));
        $header = $this->header((string) ( $row['name'] ?? '' ), null);
        // The engine installs from the update center's runner, never from a catalogue row.
        $header = ( $row['type'] ?? '' ) === 'cms'
            ? $header
            : $header->child(Component::make('button', 'update-notes-apply')->props([
                'label' => __('admin-update.update_to', ['version' => $available]),
                'icon' => 'sl.linear.download',
                'variant' => 'primary',
                'action' => 'applyUpdate',
                'rowId' => (string) $row['id'],
                'confirm' => 'admin-update.update_confirm',
            ]));

        return Schema::make([
            $header,
            Component::make('stack', self::VIEW)
                ->props(['gap' => 'lg'])
                ->children([
                    Component::make('raw', 'update-notes-body')->props([
                        'html' => view('admin-update::detail', [
                            'row' => $row,
                            'channelLabel' => $service->getChannel() === 'early'
                                ? __('admin-update.channel_early')
                                : __('admin-update.channel_stable'),
                        ])->render(),
                    ]),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new UpdateCenterPage() )->actions($ctx);
    }

    private function header(string $title, ?string $description): Component
    {
        return Component::make('page-header', self::HEAD)
            ->props(['title' => $title, 'description' => $description, 'icon' => 'sl.linear.notes'])
            ->child(Component::make('button', 'update-notes-back')->props([
                'label' => 'admin-update.notes.back',
                'icon' => 'sl.linear.arrow-left',
                'variant' => 'ghost',
                'href' => (string) url('/admin/update'),
            ]));
    }
}
