<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Surfaces;

use Flute\Admin\Packages\ApiIntegrations\Support\WebhookOptions;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Webhooks\WebhookService;

/**
 * Shared form for the webhook create/edit modals: delivery format first (it
 * decides what the address is), then the address, events and the active toggle.
 */
final class WebhookFormBuilder
{
    public const FORM_ID = 'webhook-form';

    public static function build(?WebhookSubscription $sub, string $action): Component
    {
        $isEdit = $sub !== null;

        $format = $sub->format ?? WebhookService::JSON;

        $formatField = ButtonGroup::make('format', __('admin-api-integrations.webhooks.fields.format.label'))
            ->options(WebhookOptions::formatOptions())
            ->value($format);

        $urlField = Input::make('url', __('admin-api-integrations.webhooks.fields.url.label'))
            // Not type=url: the browser's own bubble speaks the browser's language and lets http:// through; urlError() words it.
            ->placeholder('https://')
            ->pattern('https://\\S+', __('admin-api-integrations.webhooks.messages.url_https'))
            ->required();

        // The address means different things per format, so its hint follows the choice.
        $urlHints = [];
        foreach (WebhookService::FORMATS as $option) {
            $urlHints[] = Component::make('when', self::FORM_ID . '-hint-' . $option)
                ->props(['field' => 'format', 'value' => $option])
                ->child(Component::make('raw', self::FORM_ID . '-hint-' . $option . '-text')->props([
                    'html' => view('admin-api-integrations::hint', [
                        'text' => __(
                            'admin-api-integrations.webhooks.fields.url.help_'
                            . $option
                            . ( $isEdit && $option === WebhookService::JSON ? '_edit' : '' ),
                        ),
                    ])->render(),
                ]));
        }

        $events = WebhookOptions::eventChoices();
        $eventsField = Select::make('events', __('admin-api-integrations.webhooks.fields.events.label'))
            ->options($events['options'])
            ->optionsMeta($events['meta'])
            ->groups($events['groups'])
            ->help(__('admin-api-integrations.webhooks.fields.events.help'))
            ->searchable('auto')
            ->multiple()
            ->required();

        $activeField = SwitchField::make('active', __('admin-api-integrations.webhooks.fields.active.label'))->help(__(
            'admin-api-integrations.webhooks.fields.active.help',
        ));

        if ($isEdit) {
            $urlField->value($sub->url);
            $eventsField->value($sub->events);
            $activeField->value($sub->active);
        } else {
            $activeField->value(true);
        }

        $submitButton = Component::make('button', self::FORM_ID . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? 'def.save' : 'admin-api-integrations.webhooks.buttons.add',
        ]);

        $form = Form::make(self::FORM_ID)
            ->action($action)
            ->prop('creating', !$isEdit)
            ->method('post')
            ->fields([$formatField, $urlField, ...$urlHints, $eventsField, $activeField, $submitButton])
            ->rules([
                'url' => ['required', 'max:500'],
                'events' => ['required'],
            ]);

        if ($isEdit) {
            $form->bind([
                'url' => $sub->url,
                'format' => $sub->format,
                'events' => $sub->events,
                'active' => $sub->active,
            ]);
        }

        return $form;
    }
}
