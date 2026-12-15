<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use DateTimeImmutable;
use Flute\Admin\Packages\Payment\Queries\WebhookEventListQuery;
use Flute\Admin\Packages\Payment\Surfaces\WebhookEventSurface;
use Flute\Admin\Packages\Payment\Tables\WebhookEventColumns;
use Flute\Admin\Support\HubTabs;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Table\Filter;
use Flute\Admin\UI\Table\Table;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentWebhookEvent;

/**
 * Sales → Gateway notifications: what every provider sent and what became of it; a failed one can be applied again from its row.
 */
final class WebhookEventListPage extends Page
{
    public const TABLE = 'events-table';

    private const E = 'admin-payment.events.';

    public function title(): ?string
    {
        return self::E . 'title';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $state = TableState::fromQuery($ctx->all(), self::TABLE, ['receivedAt'], ['gateway', 'state', 'period']);
        $data = ( new WebhookEventListQuery() )->paginate($state);

        $states = [];
        foreach (WebhookEventListQuery::STATES as $key) {
            $states[$key] = (string) __(self::E . 'states.' . $key);
        }

        return Schema::make([
            Component::make('page-header', 'events-header')->props([
                'title' => 'admin-payment.sales.title',
                'description' => 'admin-payment.sales.description',
                'icon' => 'sl.linear.bill-list',
                'docs' => 'start/payments#invoices',
            ]),
            HubTabs::sales(),
            ...self::failedAlert($state),
            Table::make(self::TABLE)
                ->columns(WebhookEventColumns::columns())
                ->filters([
                    Filter::choices('gateway', __(self::E . 'table.gateway'), WebhookEventListQuery::gatewayOptions()),
                    Filter::choices('state', __(self::E . 'table.state'), $states),
                    Filter::period('period'),
                ])
                ->searchable(['transaction'])
                ->state($state)
                ->rows($data['rows'])
                ->total($data['total'])
                ->rowSurface(WebhookEventSurface::ID)
                ->emptyView('admin-payment::events-empty'),
        ]);
    }

    /** @return list<Component> */
    private static function failedAlert(TableState $state): array
    {
        if (( $state->filters()['state'] ?? '' ) === PaymentWebhookEvent::STATE_FAILED) {
            return [];
        }

        $failed = PaymentWebhookEvent::query()
            ->where('state', PaymentWebhookEvent::STATE_FAILED)
            ->where('receivedAt', '>=', new DateTimeImmutable('-30 days'))
            ->count();
        if ($failed === 0) {
            return [];
        }

        return [
            Component::make('alert', 'events-failed')
                ->props([
                    'variant' => 'warning',
                    'title' => __(self::E . 'failed_alert.title', [':count' => $failed]),
                    'text' => self::E . 'failed_alert.text',
                ])
                ->child(Component::make('button', 'events-failed-show')->props([
                    'label' => self::E . 'failed_alert.show',
                    'variant' => 'secondary',
                    'href' => self::url(['state' => PaymentWebhookEvent::STATE_FAILED, 'period' => '30d']),
                ])),
        ];
    }

    /** @param array<string, string> $filters gateway | state | period */
    public static function url(array $filters = []): string
    {
        $query = $filters !== [] ? '?' . http_build_query([self::TABLE . '_filters' => $filters]) : '';

        return (string) url('/admin/payment/events') . $query;
    }
}
