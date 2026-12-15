<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Surfaces;

use Flute\Admin\Packages\AvatarFrames\Support\NickStyleLook;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Color;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Services\NicknameStyleService;

/**
 * Nickname-style part of the cosmetic form: a "Look" choice with ready controls
 * (one colour, gradient, animation) whose CSS the browser composes, and the raw
 * CSS, code and order folded under "More options" for those who want them.
 */
final class NickStyleFormBuilder
{
    private const L = 'admin-avatar-frames.fields.';

    private const PRESETS = ['#ef4444', '#f97316', '#d97706', '#16a34a', '#0891b2', '#3b82f6', '#8b5cf6', '#d946ef'];

    /** @return list<Component> fields that sit between the name and the price */
    public static function fields(): array
    {
        $fonts = NicknameStyleService::fonts();

        return [
            ButtonGroup::make('look', __(self::L . 'look.label'))->options([
                NickStyleLook::COLOR => self::L . 'look.color',
                NickStyleLook::GRADIENT => self::L . 'look.gradient',
                NickStyleLook::ANIMATION => self::L . 'look.animation',
                NickStyleLook::CUSTOM => self::L . 'look.custom',
            ]),
            Component::make('raw', 'nick-style-preview')->props([
                'html' => view('admin-avatar-frames::nick-preview', ['fonts' => $fonts])->render(),
            ]),
            self::when('nick-look-color', 'look', NickStyleLook::COLOR, [self::color('solid_color')]),
            self::when('nick-look-gradient', 'look', NickStyleLook::GRADIENT, [
                Component::make('grid', 'nick-look-gradient-colors')
                    ->props(['columns' => 2, 'gap' => 'md'])
                    ->children([self::color('grad_from'), self::color('grad_to')]),
                ButtonGroup::make('grad_dir', __(self::L . 'grad_dir.label'))->options([
                    '90' => self::L . 'grad_dir.right',
                    '180' => self::L . 'grad_dir.down',
                    '135' => self::L . 'grad_dir.diagonal',
                ]),
            ]),
            self::when('nick-look-animation', 'look', NickStyleLook::ANIMATION, [
                ButtonGroup::make('anim', __(self::L . 'anim.label'))->options([
                    'shimmer' => self::L . 'anim.shimmer',
                    'pulse' => self::L . 'anim.pulse',
                    'rainbow' => self::L . 'anim.rainbow',
                ]),
                self::when('nick-anim-color', 'anim', 'shimmer,pulse', [self::color('anim_color')], 1),
                self::when('nick-anim-color2', 'anim', 'shimmer', [self::color('anim_color2')], 1),
            ]),
            Select::make('font', __(self::L . 'font.label'))->options([
                '' => __(self::L . 'font.inherit'),
            ] + array_map(static fn(array $f): string => $f['family'], $fonts)),
        ];
    }

    public static function more(bool $customLook): Component
    {
        return Component::make('disclosure', 'nick-style-more')
            ->props(['hint' => self::L . 'more.hint', 'open' => $customLook])
            ->children([
                Textarea::make('css', __(self::L . 'css.label'))
                    ->rows(10)
                    ->ai(false)
                    ->help(__(self::L . 'css.help')),
                Input::make('slug', __(self::L . 'slug.label'))
                    ->type('text')
                    ->help(__(self::L . 'slug.help')),
                Input::make('sort', __(self::L . 'sort.label'))
                    ->type('number')
                    ->help(__(self::L . 'sort.help')),
            ]);
    }

    /** @return array<string, string> */
    public static function values(?NicknameStyle $style): array
    {
        if ($style === null) {
            $last = NicknameStyle::query()->orderBy('sort', 'DESC')->limit(1)->fetchOne();

            return NickStyleLook::DEFAULTS + ['sort' => (string) ( $last === null ? 0 : $last->sort + 1 )];
        }

        return (
            NickStyleLook::parse($style->css)
            + [
                'slug' => $style->slug,
                'css' => $style->css,
                'font' => (string) $style->font,
                'sort' => (string) $style->sort,
            ]
        );
    }

    private static function color(string $name): Color
    {
        return Color::make($name, __(self::L . $name . '.label'))->presets(self::PRESETS);
    }

    /** @param list<Component> $children */
    private static function when(string $id, string $field, string $value, array $children, int $depth = 0): Component
    {
        return Component::make('when', $id)
            ->props(['field' => $field, 'value' => $value, 'depth' => $depth])
            ->children($children);
    }
}
