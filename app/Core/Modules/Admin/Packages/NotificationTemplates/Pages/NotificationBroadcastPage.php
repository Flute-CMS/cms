<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Packages\NotificationTemplates\Handlers\BroadcastAudienceAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\BroadcastMessageAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\SendBroadcastAction;
use Flute\Admin\Packages\NotificationTemplates\Handlers\SendBroadcastTestAction;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastAudienceFields;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastDraft;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastSender;
use Flute\Admin\Packages\NotificationTemplates\Support\BroadcastVariables;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Radio;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\NotificationBroadcast;
use Flute\Core\Database\Entities\User;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Services\EmailService;

/** Broadcast wizard (/admin/notification-templates/broadcast?step=...): audience, message, review, done. */
final class NotificationBroadcastPage extends Page
{
    public const BASE = '/admin/notification-templates/broadcast';

    private const STEPS = ['audience', 'message', 'review', 'done'];

    public static function url(string $step): string
    {
        return (string) url(self::BASE . '?step=' . $step);
    }

    public function title(): ?string
    {
        return 'admin-notifications.wizard.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.notifications';
    }

    public function schema(PageContext $ctx): Schema
    {
        $draft = BroadcastDraft::get();
        $step = (string) $ctx->input('step', 'audience');
        $step = in_array($step, self::STEPS, true) ? $step : 'audience';

        // A step that needs earlier answers falls back to the first missing one.
        if (in_array($step, ['message', 'review'], true) && ( !isset($draft['target']) || empty($draft['channels']) )) {
            $step = 'audience';
        } elseif ($step === 'review' && ( $draft['title'] ?? '' ) === '') {
            $step = 'message';
        }

        $body = match ($step) {
            'message' => $this->messageStep($draft),
            'review' => $this->reviewStep($draft),
            'done' => $this->doneStep((int) $ctx->input('id', 0), (int) $ctx->input('sent', 0)),
            default => $this->audienceStep($draft, $ctx),
        };

        $heading = $step === 'done' ? [] : [$this->heading($step)];

        return Schema::make([
            Component::make('wizard', 'notification-broadcast')
                ->props([
                    'title' => 'admin-notifications.wizard.title',
                    'tabs' => HubTabs::notifications()->getProp('tabs'),
                    'exitUrl' => (string) url('/admin/notification-templates'),
                    'current' => $step,
                    'steps' => [
                        [
                            'key' => 'audience',
                            'label' => 'admin-notifications.wizard.steps.audience',
                            'href' => self::url('audience'),
                        ],
                        [
                            'key' => 'message',
                            'label' => 'admin-notifications.wizard.steps.message',
                            'href' => self::url('message'),
                        ],
                        ['key' => 'review', 'label' => 'admin-notifications.wizard.steps.review'],
                        ['key' => 'done', 'label' => 'admin-notifications.wizard.steps.done'],
                    ],
                ])
                ->children(array_merge($heading, $body)),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        foreach ([
            'broadcastAudience' => BroadcastAudienceAction::class,
            'broadcastMessage' => BroadcastMessageAction::class,
            'sendBroadcastTest' => SendBroadcastTestAction::class,
            'sendBroadcast' => SendBroadcastAction::class,
        ] as $name => $handler) {
            $registry->register(ActionDescriptor::make($name)->authorize('admin.notifications')->handler($handler));
        }

        return $registry;
    }

    private function heading(string $step): Component
    {
        return Component::make('wizard-heading', 'broadcast-heading')->props([
            'title' => 'admin-notifications.wizard.' . $step . '.title',
            'lead' => 'admin-notifications.wizard.' . $step . '.lead',
        ]);
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component>
     */
    private function audienceStep(array $draft, PageContext $ctx): array
    {
        // The count line is refetched as a fragment with the form's current audience.
        $audience = $ctx->input('_fragment') === 'broadcast-count'
            ? [
                'target' => (string) $ctx->input('target', 'all'),
                'roles' => $ctx->input('roles', []),
                'users' => $ctx->input('users', []),
                'days' => $ctx->input('days'),
                'server' => $ctx->input('server'),
            ]
            : $draft;

        return [
            Form::make('broadcast-audience')
                ->action($this->actionUrl('broadcastAudience'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    ...BroadcastAudienceFields::fields($draft),
                    Component::make('raw', 'broadcast-count')->props([
                        'html' => view('admin-emails::broadcast.count', [
                            'count' => ( new BroadcastSender() )->countRecipients($audience),
                        ])->render(),
                    ]),
                    Component::make('settings-group', 'broadcast-channels')
                        ->props(['title' => 'admin-notifications.wizard.channels.title'])
                        ->children($this->channelFields($draft)),
                    $this->footer(null),
                ]),
        ];
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component>
     */
    private function messageStep(array $draft): array
    {
        return [
            Form::make('broadcast-message')
                ->action($this->actionUrl('broadcastMessage'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Input::make('title', __('admin-notifications.broadcast.notification_title'))
                        ->required()
                        ->variables(BroadcastVariables::chips())
                        ->value((string) ( $draft['title'] ?? '' )),
                    Textarea::make('content', __('admin-notifications.broadcast.notification_content'))
                        ->rows(4)
                        ->required()
                        ->variables(BroadcastVariables::chips())
                        ->help('admin-notifications.wizard.message.variables_help')
                        ->value((string) ( $draft['content'] ?? '' )),
                    Icon::make('icon', __('admin-notifications.broadcast.notification_icon'))->value(
                        (string) ( $draft['icon'] ?? 'sl.linear.bell' ),
                    ),
                    Picker::make('url', __('admin-notifications.wizard.message.link'))
                        ->source('site-pages')
                        ->single()
                        ->allowCustom()
                        ->placeholder('/shop')
                        ->help('admin-notifications.wizard.message.link_help')
                        ->value((string) ( $draft['url'] ?? '' )),
                    Component::make('section', 'broadcast-timing')
                        ->props(['title' => 'admin-notifications.wizard.message.timing'])
                        ->children([
                            Radio::make('when', __('admin-notifications.wizard.message.when'))
                                ->options([
                                    'now' => __('admin-notifications.wizard.message.now'),
                                    'later' => __('admin-notifications.wizard.message.later'),
                                ])
                                ->value(isset($draft['at']) ? 'later' : 'now'),
                            Component::make('when', 'broadcast-when-later')
                                ->props(['field' => 'when', 'value' => 'later'])
                                ->child(
                                    DatePicker::make('at', __('admin-notifications.wizard.message.at'))
                                        ->withTime()
                                        ->value((string) ( $draft['at'] ?? '' )),
                                ),
                            Input::make('rate', __('admin-notifications.wizard.message.rate'))
                                ->type('number')
                                ->suffix(__('admin-notifications.wizard.message.rate_suffix'))
                                ->placeholder(__('admin-notifications.wizard.message.rate_placeholder'))
                                ->help('admin-notifications.wizard.message.rate_help')
                                ->value(( $draft['rate'] ?? 0 ) > 0 ? (string) $draft['rate'] : ''),
                        ]),
                    $this->footer(self::url('audience')),
                ]),
        ];
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component>
     */
    private function channelFields(array $draft): array
    {
        $chosen = (array) ( $draft['channels'] ?? ['inapp'] );
        $fields = [];

        foreach (BroadcastDraft::availableChannels() as $key => $meta) {
            $fields[] = SwitchField::make('channel_' . $key, $meta['name'])
                ->help('admin-notifications.wizard.channels.' . $key)
                ->value(in_array($key, $chosen, true));
        }

        if (!EmailService::isConfigured()) {
            $fields[] = Component::make('raw', 'broadcast-mail-off')->props([
                'html' => view('admin-emails::broadcast.mail-off')->render(),
            ]);
        }

        // Telegram is offered only once a bot is set up — say so instead of hiding it silently.
        if (!isset(BroadcastDraft::availableChannels()['telegram'])) {
            $fields[] = Component::make('raw', 'broadcast-telegram-off')->props([
                'html' => view('admin-emails::broadcast.telegram-off')->render(),
            ]);
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Component>
     */
    private function reviewStep(array $draft): array
    {
        $available = BroadcastDraft::availableChannels();
        $channels = [];
        foreach ((array) ( $draft['channels'] ?? [] ) as $key) {
            if (isset($available[$key])) {
                $channels[] = $available[$key];
            }
        }

        return [
            Component::make('raw', 'broadcast-review')->props([
                'html' => view('admin-emails::broadcast.review', [
                    'audience' => BroadcastAudienceFields::label($draft),
                    'count' => ( new BroadcastSender() )->countRecipients($draft),
                    'at' => isset($draft['at']) ? date('d.m.Y H:i', (int) strtotime((string) $draft['at'])) : '',
                    'rate' => (int) ( $draft['rate'] ?? 0 ),
                    'cronOff' =>
                        ( isset($draft['at']) || ( $draft['rate'] ?? 0 ) > 0 )
                            && ( !config('app.cron_mode') || app(TaskScheduler::class)->isCronStale() ),
                    'sample' => $this->sample(),
                    'channels' => $channels,
                    'title' => (string) ( $draft['title'] ?? '' ),
                    'content' => (string) ( $draft['content'] ?? '' ),
                    'icon' => (string) ( $draft['icon'] ?? 'sl.linear.bell' ),
                    'url' => (string) ( $draft['url'] ?? '' ),
                    'back' => self::url('message'),
                ])->render(),
            ]),
        ];
    }

    /** @return list<Component> */
    private function doneStep(int $id, int $sent): array
    {
        $broadcast = $id > 0 ? NotificationBroadcast::findByPK($id) : null;
        $text = match (true) {
            !$broadcast instanceof NotificationBroadcast => __('admin-notifications.broadcast.sent', [
                'count' => $sent,
            ]),
            $broadcast->status === NotificationBroadcast::SCHEDULED => __('admin-notifications.wizard.done.scheduled', [
                'at' => carbon($broadcast->scheduledAt)->format('d.m.Y H:i'),
            ]),
            $broadcast->status === NotificationBroadcast::SENDING => __('admin-notifications.wizard.done.gradual', [
                'sent' => $sent,
                'total' => $broadcast->total,
                'rate' => $broadcast->rate,
            ]),
            default => __('admin-notifications.broadcast.sent', ['count' => $sent]),
        };

        return [
            Component::make('wizard-done', 'broadcast-done')
                ->props(['title' => 'admin-notifications.wizard.done.title', 'text' => $text])
                ->children([
                    Component::make('button', 'broadcast-done-list')->props([
                        'label' => 'admin-notifications.wizard.done.journal',
                        'variant' => 'primary',
                        'href' => (string) url(BroadcastJournalPage::URL),
                    ]),
                    Component::make('button', 'broadcast-done-again')->props([
                        'label' => 'admin-notifications.wizard.done.again',
                        'variant' => 'secondary',
                        'href' => self::url('audience'),
                    ]),
                ]),
        ];
    }

    /** @return array<string, string> the signed-in admin's values: the preview shows the text as one person sees it */
    private function sample(): array
    {
        $me = user()->getCurrentUser();

        return $me instanceof User ? BroadcastVariables::of($me) : [];
    }

    private function footer(?string $back): Component
    {
        return Component::make('wizard-footer')->props(['back' => $back]);
    }

    private function actionUrl(string $action): string
    {
        return (string) url(self::BASE . '?_action=' . $action);
    }
}
