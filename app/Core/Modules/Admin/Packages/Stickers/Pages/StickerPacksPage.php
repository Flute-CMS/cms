<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Pages;

use Flute\Admin\Packages\Stickers\Handlers\DeleteStickerAction;
use Flute\Admin\Packages\Stickers\Handlers\DeleteStickerPackAction;
use Flute\Admin\Packages\Stickers\Handlers\DescribeStickerAction;
use Flute\Admin\Packages\Stickers\Handlers\DismissStickerImportAction;
use Flute\Admin\Packages\Stickers\Handlers\FinishStickerImportAction;
use Flute\Admin\Packages\Stickers\Handlers\MoveStickerAction;
use Flute\Admin\Packages\Stickers\Handlers\MoveStickerPackAction;
use Flute\Admin\Packages\Stickers\Handlers\OpenStickerPackAction;
use Flute\Admin\Packages\Stickers\Handlers\StartStickerImportAction;
use Flute\Admin\Packages\Stickers\Handlers\ToggleStickerPackAction;
use Flute\Admin\Packages\Stickers\Handlers\UploadStickersAction;
use Flute\Admin\Packages\Stickers\Support\ImportCard;
use Flute\Admin\Packages\Stickers\Support\PackCard;
use Flute\Admin\Packages\Stickers\Surfaces\StickerPackSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;

final class StickerPacksPage extends Page
{
    public const URL = '/admin/stickers';
    public const HEADER = 'stickers-header';
    public const PACKS = 'sticker-packs';

    private const T = 'admin-stickers.';

    private const ACTIONS = [
        'openStickerPack' => OpenStickerPackAction::class,
        'togglePack' => ToggleStickerPackAction::class,
        'movePack' => MoveStickerPackAction::class,
        'deletePack' => DeleteStickerPackAction::class,
        'uploadStickers' => UploadStickersAction::class,
        'describeSticker' => DescribeStickerAction::class,
        'moveSticker' => MoveStickerAction::class,
        'deleteSticker' => DeleteStickerAction::class,
        'startStickerImport' => StartStickerImportAction::class,
        'finishStickerImport' => FinishStickerImportAction::class,
        'dismissStickerImport' => DismissStickerImportAction::class,
    ];

    public static function actionUrl(string $action): string
    {
        return (string) url(self::URL . '?_action=' . $action);
    }

    public function title(): ?string
    {
        return self::T . 'title';
    }

    public function permission(): string|array|null
    {
        return 'admin.stickers';
    }

    public function schema(PageContext $ctx): Schema
    {
        if ($ctx->input('_fragment') === ImportCard::PROGRESS) {
            // The poll moves the import along when no queue worker does; other clicks must not wait on the session.
            session()->close();

            return Schema::make([ImportCard::progress(step: true)]);
        }

        $catalog = app(StickerCatalog::class);
        $packs = $catalog->packs();
        $stickers = $catalog->grouped(array_map(static fn(StickerPack $pack): int => $pack->id, $packs));
        $roleNames = $packs !== [] ? PackCard::roleNames() : [];
        $last = count($packs) - 1;

        $cards = [];
        foreach ($packs as $i => $pack) {
            $cards[] = PackCard::make(
                $pack,
                $stickers[$pack->id] ?? [],
                $roleNames,
                first: $i === 0,
                last: $i === $last,
            );
        }

        return Schema::make([
            Component::make('page-header', self::HEADER)
                ->props(['title' => self::T . 'title', 'description' => self::T . 'description'])
                ->children(
                    $packs === []
                        ? []
                        : [
                            Component::make('button', 'stickers-add')->props([
                                'label' => self::T . 'pack.create',
                                'icon' => 'sl.linear.add-circle',
                                'variant' => 'primary',
                                'surface' => StickerPackSurface::ID,
                            ]),
                        ],
                ),
            Component::make('split', 'stickers-body')
                ->props(['side' => 'md'])
                ->children([
                    Component::make('stack', self::PACKS)
                        ->props(['gap' => 'lg'])
                        ->children($cards !== [] ? $cards : [self::empty()]),
                    ImportCard::make($ctx),
                ]),
            Component::make('raw', 'stickers-script')->props(['html' => view('admin-stickers::script')->render()]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        foreach (self::ACTIONS as $name => $handler) {
            $registry->register(
                ActionDescriptor::make($name)->authorize(StickerCatalog::PERMISSION)->handler($handler),
            );
        }

        return $registry;
    }

    private static function empty(): Component
    {
        return Component::make('empty-state', 'sticker-packs-empty')
            ->props([
                'title' => self::T . 'empty.title',
                'description' => self::T . 'empty.text',
                'icon' => 'sl.linear.smile-circle',
            ])
            ->children([
                Component::make('button', 'sticker-packs-empty-create')->props([
                    'label' => self::T . 'empty.create',
                    'variant' => 'primary',
                    'surface' => StickerPackSurface::ID,
                ]),
                ...(
                    TelegramStickerImport::hasToken()
                        ? [Component::make('button', 'sticker-packs-empty-import')->props([
                            'label' => self::T . 'empty.import',
                            'variant' => 'secondary',
                            'href' => '#' . ImportCard::FIELD_ID,
                        ])]
                        : []
                ),
            ]);
    }
}
