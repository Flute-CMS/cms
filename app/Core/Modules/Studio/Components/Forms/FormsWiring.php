<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Forms;

use Flute\Core\Modules\Studio\Http\FormSubmitController;
use Flute\Core\Webhooks\WebhookEvents;

final class FormsWiring
{
    public static function boot(): void
    {
        router()->registerAttributeRoutesFromClass(FormSubmitController::class);
        notification_templates()->registerProvider(new FormNotifications());

        WebhookEvents::register(
            FormDelivery::EVENT,
            'studio.forms.webhook.event',
            FormDelivery::PERMISSION,
            FormDelivery::card(...),
        );
    }
}
