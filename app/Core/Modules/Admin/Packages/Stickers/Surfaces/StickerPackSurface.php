<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Surfaces;

use Flute\Admin\Packages\Stickers\Handlers\SaveStickerPackAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerPacks;

/** A new pack (no id) or the name and roles of one. Packs have no per-record policy: the permission is the gate. */
final class StickerPackSurface implements AdminSurface
{
    public const ID = 'stickers.pack';

    private const T = 'admin-stickers.';

    public static function url(int $packId): string
    {
        return (string) url('/admin/ui/surface?_surface=' . self::ID . '&id=' . $packId);
    }

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(StickerCatalog::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('save')
                ->authorize(StickerCatalog::PERMISSION)
                ->handler(SaveStickerPackAction::class),
        );
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id', 0);

        return $id > 0 ? StickerPack::findByPK($id) : null;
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
        $pack = $this->resolveRecord($context);
        if ($pack === null && (int) $context->input('id', 0) > 0) {
            return null;
        }

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', 'sticker-pack-header')->props([
                'title' => $pack instanceof StickerPack ? self::T . 'pack.edit_title' : self::T . 'pack.create',
            ]),
            Form::make('sticker-pack-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=save'))
                ->method('post')
                ->fields([
                    Hidden::make('id')->value($pack instanceof StickerPack ? $pack->id : 0),
                    Input::make('title', __(self::T . 'fields.title'))
                        ->required()
                        ->placeholder(__(self::T . 'fields.title_placeholder'))
                        ->prop('maxlength', StickerPacks::MAX_TITLE)
                        ->ai(false)
                        ->value($pack instanceof StickerPack ? $pack->title : ''),
                    Picker::make('roles', __(self::T . 'fields.roles'))
                        ->source('roles')
                        ->placeholder(__(self::T . 'fields.roles_all'))
                        ->help(__(self::T . 'fields.roles_help'))
                        ->value(
                            $pack instanceof StickerPack ? array_map(strval(...), (array) ( $pack->roles ?? [] )) : [],
                        ),
                    Component::make('button', 'sticker-pack-submit')->props([
                        'label' => $pack instanceof StickerPack ? 'def.save' : self::T . 'pack.create_submit',
                        'type' => 'submit',
                    ]),
                ]),
        ]));
    }
}
