<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Surfaces;

use Flute\Admin\Packages\AvatarFrames\Support\NickStyleLook;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Media;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Enums\CosmeticKind;

/**
 * Shared create/edit form for every cosmetic kind: name, the kind's own fields (an
 * image, or the nickname-style look from {@see NickStyleFormBuilder}), price, active.
 * Markup-free: the renderer maps each field to its Blade partial.
 */
final class AvatarFrameFormBuilder
{
    public const FORM_ID = 'avatar-frame-form';

    public static function build(
        CosmeticKind $kind,
        AvatarFrame|ProfileEffect|NicknameStyle|null $item,
        string $action,
    ): Component {
        $isEdit = $item !== null;
        $isStyle = $kind === CosmeticKind::NickStyle;

        $style = $item instanceof NicknameStyle ? $item : null;
        $values = $isStyle ? NickStyleFormBuilder::values($style) : [];
        $customLook = ( $values['look'] ?? '' ) === NickStyleLook::CUSTOM;

        $name = Input::make('name', __('admin-avatar-frames.fields.name.label'))->type('text')->required();
        $isFrame = $kind === CosmeticKind::Frame || $kind === CosmeticKind::ProfileFrame;
        $fields = [$isFrame ? $name->placeholder(__('admin-avatar-frames.fields.name.placeholder')) : $name];

        if ($isStyle) {
            array_unshift($fields, Component::make('raw', 'nick-style-ai')->props([
                'html' => view('admin-avatar-frames::nick-ai', ['offer' => ai()->offer()])->render(),
            ]));
            array_push($fields, ...NickStyleFormBuilder::fields());
        } else {
            $fields[] = Media::make('image', __('admin-avatar-frames.fields.image.label'))
                ->accept('image/*')
                ->help(__('admin-avatar-frames.kinds.' . $kind->value . '.image_help'))
                ->required();
        }

        $fields[] = Input::make('price', __('admin-avatar-frames.fields.price.label'))
            ->type('number')
            ->suffix((string) config('lk.currency_view'))
            ->help(__('admin-avatar-frames.fields.price.help'));
        $fields[] = SwitchField::make('active', __('admin-avatar-frames.fields.active.label'))->help(__(
            'admin-avatar-frames.fields.active.help',
        ));
        if ($isStyle) {
            $fields[] = NickStyleFormBuilder::more($customLook);
        }
        $fields[] = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'def.create',
        ]);

        $values += ['active' => true, 'price' => '0'];
        if ($isEdit) {
            $values = ['name' => $item->name, 'active' => $item->active, 'price' => (string) $item->price] + $values;
            if (!$item instanceof NicknameStyle) {
                $values['image'] = $item->image;
            }
        }

        return Form::make(self::FORM_ID)
            ->action($action)
            ->method('post')
            ->fields($fields)
            ->rules(['name' => ['required', 'max:255']])
            ->bind($values);
    }
}
