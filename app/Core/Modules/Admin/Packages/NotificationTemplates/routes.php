<?php

declare(strict_types = 1);

use Flute\Admin\Packages\NotificationTemplates\Controllers\AdminNotificationsController;
use Flute\Admin\Packages\NotificationTemplates\Controllers\EmailPreviewController;
use Flute\Admin\Packages\NotificationTemplates\Pages\BroadcastJournalPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\EmailLayoutPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\EmailTemplateEditPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\EmailTemplateListPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationBroadcastPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationPreferencesPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationTemplateEditPage;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationTemplateListPage;
use Flute\Core\Router\Router;

Router::page('/admin/notification-templates', NotificationTemplateListPage::class);
Router::page(NotificationBroadcastPage::BASE, NotificationBroadcastPage::class);
Router::page(BroadcastJournalPage::URL, BroadcastJournalPage::class);
Router::page('/admin/notification-templates/{id}', NotificationTemplateEditPage::class)->where('id', '\\d+');
Router::page(NotificationPreferencesPage::URL, NotificationPreferencesPage::class);

// Static e-mail routes before the {key} page; keys always contain a dot, so they never collide.
router()
    ->post('/admin/email-templates/preview', [EmailPreviewController::class, 'preview'])
    ->middleware(['can:admin.notifications.view', 'csrf']);
router()
    ->post('/admin/email-templates/test', [EmailPreviewController::class, 'test'])
    ->middleware(['can:admin.notifications', 'csrf', 'throttle:user,10,60']);
Router::page(EmailTemplateListPage::URL, EmailTemplateListPage::class);
Router::page(EmailLayoutPage::URL, EmailLayoutPage::class);
Router::page('/admin/email-templates/{key}', EmailTemplateEditPage::class)->where('key', '[a-z0-9_\-]+\.[a-z0-9_.\-]+');

// Shell bell: any admin reads their own feed, no extra grant beyond panel access.
router()->get('/admin/notifications/feed', [AdminNotificationsController::class, 'feed'])->middleware('can:admin');
router()
    ->post('/admin/notifications/read-all', [AdminNotificationsController::class, 'readAll'])
    ->middleware(['can:admin', 'csrf']);
router()
    ->post('/admin/notifications/{id<\d+>}/read', [AdminNotificationsController::class, 'read'])
    ->middleware(['can:admin', 'csrf']);
router()
    ->post('/admin/notifications/{id<\d+>}/delete', [AdminNotificationsController::class, 'delete'])
    ->middleware(['can:admin', 'csrf']);
