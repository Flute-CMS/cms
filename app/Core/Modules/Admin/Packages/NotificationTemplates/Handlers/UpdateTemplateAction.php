<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Handlers;

use Flute\Admin\Packages\NotificationTemplates\Forms\NotificationTemplateForm;
use Flute\Admin\Packages\NotificationTemplates\Pages\NotificationTemplateEditPage;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;
use Throwable;

/** Persists the notification-template editor page. Per-record authorization runs before any mutation (IDOR). */
final class UpdateTemplateAction
{
    private const STYLES = ['primary', 'secondary', 'outline', 'danger'];

    private const ACTIONS = ['navigate', 'dismiss', 'api'];

    public function __invoke(PageContext $ctx): ActionResult
    {
        $template = NotificationTemplateEditPage::record($ctx);

        if ($template === null) {
            return ActionResult::make()->toast(__('admin-notifications.errors.not_found'), 'error');
        }

        app(AdminAuthorization::class)->authorizeRecord(
            $template,
            'notificationTemplate.update',
            'admin.notifications',
        );

        $names = NotificationTemplateForm::names($template);
        $title = NotificationTemplateForm::keepKey((string) $template->title, $ctx->input('title', ''), $names);
        $content = NotificationTemplateForm::keepKey((string) $template->content, $ctx->input('content', ''), $names);

        $errors = [];
        if ($title === '') {
            $errors['title'] = __('admin-notifications.hints.title_required');
        }
        if ($content === '') {
            $errors['content'] = __('admin-notifications.hints.content_required');
        }

        $buttons = $this->buttons($template, $ctx->input('buttons'));
        if (is_string($buttons)) {
            $errors['buttons'] = $buttons;
            $buttons = [];
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        try {
            app(NotificationTemplateService::class)->update($template, [
                'title' => $title,
                'content' => $content,
                'icon' => ( $icon = trim((string) $ctx->input('icon', '')) ) !== '' ? $icon : null,
                'components' => $this->components($template, $buttons),
                'channels' => $this->resolveChannels($ctx),
                'is_enabled' => $this->isOn($ctx->input('is_enabled')),
            ]);
            ( new ContentAuditRecorder() )->notificationTemplate('admin.notification_template.updated', $template);
        } catch (Throwable $e) {
            logs()->error($e);

            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()
            ->toast(__('admin-notifications.messages.saved'), 'success')
            ->markClean(NotificationTemplateForm::ID)
            ->withDedicatedAudit();
    }

    /**
     * Posted rows → stored buttons. An untouched translated label keeps its key.
     *
     * @return list<array<string, string>>|string rows, or an error message
     */
    private function buttons(NotificationTemplate $template, mixed $posted): array|string
    {
        $storedLabels = [];
        foreach ($template->getComponents() as $component) {
            if (is_array($component) && ( $component['type'] ?? '' ) === 'actions') {
                foreach ((array) ( $component['buttons'] ?? [] ) as $button) {
                    if (is_array($button) && is_string($button['label'] ?? null)) {
                        $storedLabels[] = $button['label'];
                    }
                }
            }
        }

        $rows = [];
        foreach (is_array($posted) ? $posted : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = trim((string) ( is_scalar($row['label'] ?? null) ? $row['label'] : '' ));
            if ($label === '') {
                continue;
            }

            $action = in_array($row['action'] ?? '', self::ACTIONS, true) ? (string) $row['action'] : 'navigate';
            $url = trim((string) ( is_scalar($row['url'] ?? null) ? $row['url'] : '' ));
            if ($action !== 'dismiss' && $url === '') {
                return __('admin-notifications.buttons.needs_link', ['label' => $label]);
            }

            foreach ($storedLabels as $stored) {
                $label = NotificationTemplateForm::keepKey($stored, $label);
            }

            $button = [
                'label' => $label,
                'style' => in_array($row['style'] ?? '', self::STYLES, true) ? (string) $row['style'] : 'primary',
                'action' => $action,
            ];
            if ($action !== 'dismiss') {
                $button['url'] = $url;
            }
            if (( $row['target'] ?? '' ) === '_blank') {
                $button['target'] = '_blank';
            }
            if (in_array($row['method'] ?? '', ['post', 'put', 'delete'], true)) {
                $button['method'] = (string) $row['method'];
            }
            $rows[] = $button;
        }

        return $rows;
    }

    /**
     * @param list<array<string, string>> $buttons
     * @return array<int|string, mixed>|null
     */
    private function components(NotificationTemplate $template, array $buttons): ?array
    {
        $kept = array_values(array_filter(
            $template->getComponents(),
            static fn($c): bool => !is_array($c) || ( $c['type'] ?? '' ) !== 'actions',
        ));

        if ($buttons !== []) {
            $kept[] = ['type' => 'actions', 'buttons' => $buttons];
        }

        return $kept !== [] ? $kept : null;
    }

    /**
     * @return list<string>
     */
    private function resolveChannels(PageContext $ctx): array
    {
        $channels = [];
        foreach (array_keys(app(NotificationTemplateService::class)->getChannels()) as $key) {
            if ($this->isOn($ctx->input('channels_' . $key))) {
                $channels[] = (string) $key;
            }
        }

        return $channels !== [] ? $channels : ['inapp'];
    }

    private function isOn(mixed $value): bool
    {
        return $value === true || $value === '1' || $value === 'true' || $value === 'on' || $value === 1;
    }
}
