<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Builds the shared promo-code create/edit body; edit binds the existing values plus a hidden id that the update re-resolves.
 */
final class PromoFormBuilder
{
    public const FORM_ID = 'promo-form';

    /**
     * @return list<Component>
     */
    public static function fields(?PromoCode $code, string $action): array
    {
        $isEdit = $code !== null;
        $f = 'admin-payment.fields.promo.';
        $unit = (string) config('lk.currency_view');

        $codeField = Input::make('code', __($f . 'code.label'))
            ->type('text')
            ->placeholder(__($f . 'code.placeholder'))
            ->help(__($f . 'code.help'))
            ->required();

        $type = ButtonGroup::make('type', __($f . 'type.label'))->options([
            'percentage' => __($f . 'type.percentage'),
            'amount' => __($f . 'type.amount'),
        ]);

        // One input per kind: each carries its own unit, and `when` only hides; flat, as it is the value itself, not a follow-up.
        $percent = Input::make('value_percent', __($f . 'value.label'))
            ->type('number')
            ->suffix('%')
            ->placeholder(__($f . 'value.placeholder'))
            ->help(__($f . 'value.help_percent'))
            ->required();
        $amount = Input::make('value_amount', __($f . 'value.label'))
            ->type('number')
            ->suffix($unit)
            ->placeholder(__($f . 'value.placeholder'))
            ->help(__($f . 'value.help_amount', [':unit' => $unit]))
            ->required();

        $maxUsages = Input::make('max_usages', __($f . 'max_usages.label'))
            ->type('number')
            ->placeholder(__($f . 'max_usages.placeholder'));

        $maxPerUser = Input::make('max_uses_per_user', __($f . 'max_uses_per_user.label'))
            ->type('number')
            ->placeholder('1')
            ->help(__($f . 'max_uses_per_user.help'));

        $minAmount = Input::make('minimum_amount', __($f . 'minimum_amount.label'))
            ->type('number')
            ->placeholder(__($f . 'minimum_amount.placeholder'))
            ->help(__($f . 'minimum_amount.help', [':unit' => $unit]))
            ->suffix($unit);

        $expires = DatePicker::make('expires_at', __($f . 'expires_at.label'))
            ->withTime()
            ->help(__($f . 'expires_at.help'));

        $roles = Picker::make('allowed_roles', __($f . 'allowed_roles.label'))
            ->source('roles')
            ->help(
                __($f . 'allowed_roles.help')
                    . (
                        user()->can('admin.roles')
                            ? ' ' . __($f . 'allowed_roles.new', [':url' => (string) url('/admin/roles')])
                            : ''
                    ),
            );

        $bound = [
            'code' => '',
            'type' => 'percentage',
            'value_percent' => '',
            'value_amount' => '',
            'max_usages' => '',
            'max_uses_per_user' => '',
            'minimum_amount' => '',
            'expires_at' => '',
            'allowed_roles' => [],
        ];

        $fields = [
            $codeField,
            $type,
            Component::make('when', self::FORM_ID . '-percent')
                ->props(['field' => 'type', 'value' => 'percentage', 'indent' => false])
                ->children([$percent]),
            Component::make('when', self::FORM_ID . '-amount')
                ->props(['field' => 'type', 'value' => 'amount', 'indent' => false])
                ->children([$amount]),
            Component::make('disclosure', self::FORM_ID . '-more')
                ->props([
                    'label' => 'admin-payment.more_options',
                    'hint' => 'admin-payment.fields.promo.more_hint',
                    'open' =>
                        $isEdit
                            && (
                                $code->max_usages !== null
                                || $code->max_uses_per_user !== null
                                || $code->minimum_amount !== null
                                || $code->expires_at !== null
                                || $code->roles !== []
                            ),
                ])
                ->children([
                    Component::make('grid', self::FORM_ID . '-limits')
                        ->props(['columns' => 2])
                        ->children([$maxUsages, $maxPerUser]),
                    $minAmount,
                    $expires,
                    $roles,
                ]),
        ];

        if ($isEdit) {
            $selectedRoles = array_map(static fn($r) => (string) $r->id, $code->roles);
            $isPercent = $code->type === 'percentage';

            $bound = [
                'code' => $code->code,
                'type' => $code->type,
                'value_percent' => $isPercent ? (string) $code->value : '',
                'value_amount' => $isPercent ? '' : (string) $code->value,
                'max_usages' => $code->max_usages !== null ? (string) $code->max_usages : '',
                'max_uses_per_user' => $code->max_uses_per_user !== null ? (string) $code->max_uses_per_user : '',
                'minimum_amount' => $code->minimum_amount !== null ? (string) $code->minimum_amount : '',
                // The kit datepicker reads and writes `Y-m-d H:i`, not the native input's ISO form.
                'expires_at' => $code->expires_at ? $code->expires_at->format('Y-m-d H:i') : '',
                'allowed_roles' => $selectedRoles,
            ];

            $fields[] = Hidden::make('id')->value((string) $code->id);
            $bound['id'] = (string) $code->id;
        }

        $fields[] = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'admin-payment.buttons.add_promo',
        ]);

        $form = Form::make(self::FORM_ID)
            ->action($action)
            ->method('post')
            ->fields($fields)
            ->rules(['code' => ['required', 'max:255']])
            ->bind($bound);

        return [$form];
    }
}
