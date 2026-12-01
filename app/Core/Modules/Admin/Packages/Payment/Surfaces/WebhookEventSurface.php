<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Payment\Handlers\ReplayWebhookEventAction;
use Flute\Admin\Packages\Payment\Queries\WebhookEventListQuery;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\PaymentWebhookEvent;

/**
 * One gateway notification: what arrived (masked before storage) and what became of it. Replaying needs a fresh sign-in.
 */
final class WebhookEventSurface implements AdminSurface
{
    public const ID = 'payment.event';

    private const E = 'admin-payment.events.';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.payments');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();
        $registry->register(
            ActionDescriptor::make('replay')
                ->authorize('admin.payments')
                ->authorizeRecord(
                    fn(PageContext $c): ?object => $this->resolveRecord($c),
                    'payment-events.replay',
                    'admin.payments',
                )
                ->requiresElevation()
                ->handler(ReplayWebhookEventAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return PaymentWebhookEvent::findByPK((int) $context->input('id'));
    }

    public function recordAbility(): ?string
    {
        return 'payment-events.view';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.payments';
    }

    public function render(PageContext $context): ?string
    {
        $row = WebhookEventListQuery::find((int) $context->input('id'));
        if ($row === null) {
            return null;
        }

        $view = WebhookEventListQuery::toRow($row);

        $children = [
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __(self::E . 'detail_title', [':gateway' => $view['gateway']]),
                'description' => $view['receivedAt'],
            ]),
            Component::make('fact-list', self::ID . '-facts')->props([
                'columns' => 2,
                'items' => [
                    ['label' => self::E . 'table.state', 'value' => $view['stateLabel']],
                    ['label' => self::E . 'table.reason', 'value' => $view['reason']],
                    ['label' => self::E . 'table.origin', 'value' => $view['origin']],
                    ['label' => self::E . 'table.type', 'value' => $view['type']],
                    ['label' => self::E . 'table.invoice', 'value' => $view['transaction'], 'copy' => true],
                    ['label' => self::E . 'table.amount', 'value' => $view['amount']],
                    ['label' => self::E . 'external_id', 'value' => (string) ( $row['external_id'] ?? '' )],
                    ['label' => self::E . 'event_id', 'value' => (string) ( $row['event_id'] ?? '' )],
                    ['label' => self::E . 'gateway_reason', 'value' => (string) ( $row['event_reason'] ?? '' )],
                    ['label' => self::E . 'attempts', 'value' => (string) $view['attempts']],
                    ['label' => self::E . 'ip', 'value' => (string) ( $row['ip'] ?? '' )],
                    ['label' => self::E . 'method', 'value' => (string) ( $row['http_method'] ?? '' )],
                ],
            ]),
        ];

        $parts = array_values(array_filter(
            [
                ['label' => self::E . 'headers', 'text' => self::pretty((string) ( $row['headers'] ?? '' ))],
                ['label' => self::E . 'body', 'text' => self::pretty((string) ( $row['body'] ?? '' ))],
            ],
            static fn(array $part): bool => $part['text'] !== '',
        ));
        $children[] = $parts !== []
            ? Component::make('raw', self::ID . '-request')->props([
                'html' => (string) view('admin-payment::event-request', ['parts' => $parts])->render(),
            ])
            : Component::make('alert', self::ID . '-no-request')->props([
                'variant' => 'info',
                'text' => self::E . 'no_request',
            ]);

        if ($view['replayable'] && $context->can('admin.payments')) {
            $children[] = Form::make('payment-event-replay')
                ->action((string) url(
                    '/admin/ui/action?_surface=' . self::ID . '&_action=replay&id=' . (int) $row['id'],
                ))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Component::make('alert', self::ID . '-replay-note')->props([
                        'variant' => 'warning',
                        'text' => self::E . 'replay_note',
                    ]),
                    Hidden::make('id')->value((string) (int) $row['id']),
                    Component::make('button', 'payment-event-replay-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'label' => self::E . 'replay',
                    ]),
                ]);
        }

        return AdminUI::renderer()->render(Schema::make($children));
    }

    /** A JSON document is easier to read indented; anything else is shown as stored. */
    private static function pretty(string $stored): string
    {
        $decoded = json_decode($stored, true);

        return is_array($decoded)
            ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $stored;
    }
}
