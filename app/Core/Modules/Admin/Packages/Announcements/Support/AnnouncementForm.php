<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Support;

use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Media;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementRules;

/** The announcement form: five cards, dependent fields revealed with `when`. */
final class AnnouncementForm
{
    public const ID = 'announcement-form';

    private const L = 'admin-announcements.';

    /** A new record has no publish switch: its two submit buttons decide, so the state is set in one place. */
    public static function make(Announcement $a, string $action, bool $isNew): Form
    {
        $date = static fn(?\DateTimeImmutable $d): string => $d?->format('Y-m-d H:i') ?? '';

        return Form::make(self::ID)
            ->action($action)
            ->method('post')
            ->fields([
                self::card('content', [
                    self::choice('type', ['bar', 'popup'], 'type.')->value($a->type),
                    Input::make('title', __(self::L . 'fields.title'))
                        ->translatable()
                        ->value($a->title ?? '')
                        ->placeholder(__(self::L . 'fields.title_placeholder')),
                    Textarea::make('text', __(self::L . 'fields.text'))
                        ->translatable()
                        ->rows(3)
                        ->required()
                        ->value($a->text)
                        ->placeholder(__(self::L . 'fields.text_placeholder')),
                    Media::make('image', __(self::L . 'fields.image'))->value($a->image ?? ''),
                    Icon::make('icon', __(self::L . 'fields.icon'))
                        ->value($a->icon ?? '')
                        ->help(__(self::L . 'fields.icon_help')),
                    self::choice('style', ['neutral', 'accent', 'warning', 'success'], 'options.style.')
                        ->value($a->style),
                ]),
                self::card('buttons', self::buttons($a)),
                self::card('schedule', [
                    ...(
                        $isNew
                            ? []
                            : [
                                SwitchField::make('published', __(self::L . 'fields.published'))
                                    ->value($a->status === 'published')
                                    ->help(__(self::L . 'fields.published_help')),
                            ]
                    ),
                    Component::make('grid', 'announcement-dates')
                        ->props(['columns' => 2])
                        ->children([
                            DatePicker::make('starts_at', __(self::L . 'fields.starts_at'))
                                ->withTime()
                                ->value($date($a->startsAt))
                                ->help(
                                    __(self::L . 'fields.starts_at_help') . ' '
                                        . __(self::L . 'fields.timezone', [':tz' => date_default_timezone_get()]),
                                ),
                            DatePicker::make('ends_at', __(self::L . 'fields.ends_at'))
                                ->withTime()
                                ->value($date($a->endsAt))
                                ->help(__(self::L . 'fields.ends_at_help')),
                        ]),
                    DatePicker::make('countdown_at', __(self::L . 'fields.countdown_at'))
                        ->withTime()
                        ->value($date($a->countdownAt))
                        ->help(
                            __(self::L . 'fields.countdown_at_help') . ' '
                                . __(self::L . 'fields.timezone', [':tz' => date_default_timezone_get()]),
                        ),
                    Component::make('when', 'announcement-after')
                        ->props(['field' => 'countdown_at'])
                        ->child(
                            Textarea::make('after_text', __(self::L . 'fields.after_text'))
                                ->translatable()
                                ->rows(2)
                                ->value($a->afterText ?? '')
                                ->placeholder(__(self::L . 'fields.after_text_placeholder'))
                                ->help(__(self::L . 'fields.after_text_help')),
                        ),
                ]),
                self::card('audience', [
                    self::choice('audience', ['all', 'guests', 'users', 'roles'], 'options.audience.')
                        ->value($a->audience),
                    Component::make('when', 'announcement-roles')
                        ->props(['field' => 'audience', 'value' => 'roles'])
                        ->child(
                            Picker::make('roles', __(self::L . 'fields.roles'))
                                ->source('roles')
                                ->value(array_map('strval', $a->roles ?? [])),
                        ),
                    self::choice('pages_mode', ['all', 'only', 'except'], 'options.pages_mode.')->value($a->pagesMode),
                    Component::make('when', 'announcement-pages')
                        ->props(['field' => 'pages_mode', 'value' => 'only,except'])
                        ->child(
                            Picker::make('pages', __(self::L . 'fields.pages'))
                                ->source('site-pages')
                                ->allowCustom()
                                ->value(AnnouncementRules::patterns((string) $a->pages))
                                ->help(__(self::L . 'fields.pages_help')),
                        ),
                ]),
                self::card('behaviour', self::behaviour($a)),
            ])
            ->rules(['text' => ['required']]);
    }

    /** @return list<Component> */
    private static function buttons(Announcement $a): array
    {
        return [
            ...self::button(
                'button',
                $a->buttonLabel,
                $a->buttonUrl,
                $a->buttonStyle,
                $a->buttonIcon,
                $a->buttonNewTab,
            ),
            Component::make('disclosure', 'announcement-second-button')
                ->props(['label' => self::L . 'fields.second_button', 'open' => $a->secondaryButtonLabel !== null])
                ->children(self::button(
                    'secondary_button',
                    $a->secondaryButtonLabel,
                    $a->secondaryButtonUrl,
                    $a->secondaryButtonStyle,
                    $a->secondaryButtonIcon,
                    $a->secondaryButtonNewTab,
                )),
            Picker::make('url', __(self::L . 'fields.url'))
                ->source('site-pages')
                ->single()
                ->allowCustom()
                ->value($a->url ?? '')
                ->placeholder(__(self::L . 'fields.button_url_placeholder'))
                ->help(__(self::L . 'fields.url_help')),
        ];
    }

    /** @return list<Component> */
    private static function button(
        string $name,
        ?string $label,
        ?string $url,
        string $style,
        ?string $icon,
        bool $newTab,
    ): array {
        $styles = self::choice(
            $name . '_style',
            AnnouncementRules::BUTTON_STYLES,
            'options.button_style.',
            'button_style',
        );

        return [
            Component::make('grid', 'announcement-' . $name)
                ->props(['columns' => 2])
                ->children([
                    Input::make($name . '_label', __(self::L . 'fields.button_label'))
                        ->translatable()
                        ->value($label ?? '')
                        ->placeholder(__(self::L . 'fields.' . $name . '_label_placeholder')),
                    Picker::make($name . '_url', __(self::L . 'fields.button_url'))
                        ->source('site-pages')
                        ->single()
                        ->allowCustom()
                        ->value($url ?? '')
                        ->placeholder(__(self::L . 'fields.button_url_placeholder'))
                        ->help(__(self::L . 'fields.button_url_help')),
                ]),
            Component::make('grid', 'announcement-' . $name . '-look')
                ->props(['columns' => 2])
                ->children([
                    $styles->value($style),
                    Icon::make($name . '_icon', __(self::L . 'fields.button_icon'))->value($icon ?? ''),
                ]),
            SwitchField::make($name . '_new_tab', __(self::L . 'fields.button_new_tab'))->value($newTab),
        ];
    }

    /** @return list<Component> */
    private static function behaviour(Announcement $a): array
    {
        return [
            Component::make('when', 'announcement-bar-only')
                ->props(['field' => 'type', 'value' => 'bar', 'indent' => false])
                ->child(SwitchField::make('dismissible', __(self::L . 'fields.dismissible'))->value($a->dismissible)),
            Component::make('when', 'announcement-popup-only')
                ->props(['field' => 'type', 'value' => 'popup', 'indent' => false])
                ->children([
                    self::choice('popup_trigger', ['load', 'delay', 'exit'], 'options.trigger.', 'trigger')
                        ->value($a->popupTrigger),
                    Component::make('when', 'announcement-delay')
                        ->props(['field' => 'popup_trigger', 'value' => 'delay', 'depth' => 1])
                        ->child(
                            Input::make('popup_delay', __(self::L . 'fields.delay'))
                                ->type('number')
                                ->value((string) $a->popupDelay),
                        ),
                    self::choice('frequency', ['once', 'session', 'always'], 'options.frequency.')
                        ->value($a->frequency),
                ]),
            self::choice('dismiss_scope', ['browser', 'user'], 'options.dismiss_scope.')->value($a->dismissScope),
            Input::make('priority', __(self::L . 'fields.priority'))
                ->type('number')
                ->value((string) $a->priority)
                ->help(__(self::L . 'fields.priority_help')),
        ];
    }

    /** @param list<Component> $fields */
    private static function card(string $key, array $fields): Component
    {
        return Component::make('card', 'announcement-' . $key)
            ->props(['title' => self::L . 'cards.' . $key])
            ->children($fields);
    }

    /** @param list<string> $values */
    private static function choice(string $name, array $values, string $prefix, ?string $label = null): ButtonGroup
    {
        $options = [];
        foreach ($values as $value) {
            $options[$value] = __(self::L . $prefix . $value);
        }

        return ButtonGroup::make($name, __(self::L . 'fields.' . ( $label ?? $name )))->options($options);
    }
}
