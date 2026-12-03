<?php

declare(strict_types = 1);

use Flute\Admin\Packages\ApiIntegrations\Pages\OAuthClientListPage;
use Flute\Admin\Packages\ApiIntegrations\Pages\WebhookListPage;
use Flute\Core\Router\Router;

Router::page('/admin/oauth-clients', OAuthClientListPage::class);
Router::page('/admin/webhooks', WebhookListPage::class);
