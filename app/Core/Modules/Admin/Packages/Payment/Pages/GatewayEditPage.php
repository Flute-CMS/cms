<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\CheckGatewayAction;
use Flute\Admin\Packages\Payment\Handlers\DeleteGatewayAction;
use Flute\Admin\Packages\Payment\Handlers\ToggleGatewayAction;
use Flute\Admin\Packages\Payment\Handlers\UpdateGatewayAction;
use Flute\Admin\Packages\Payment\Support\DriverFields;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\Packages\Payment\Surfaces\GatewayFormBuilder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Contracts\ChecksCredentials;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Throwable;

/**
 * One payment method as a full page: on/off and delete in the header, then the settings as cards. Driver secrets are never echoed back.
 */
final class GatewayEditPage extends Page
{
    public const BODY = 'gateway-view';

    private const FORM = 'gateway-form';

    public function title(): ?string
    {
        return 'admin-payment.title.gateway';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $gateway = $this->gateway($ctx);
        $back = Component::make('raw', 'gateway-back')->props([
            'html' => (string) view('admin-payment::back', [
                'url' => (string) url('/admin/payment/gateways'),
                'label' => 'admin-payment.accept.title',
            ])->toHtml(),
        ]);

        if ($gateway === null) {
            return Schema::make([
                $back,
                Component::make('empty-state', 'gateway-missing')->props([
                    'icon' => 'sl.linear.card',
                    'title' => 'admin-payment.messages.gateway_not_found',
                ]),
            ]);
        }

        $hasDriver = app(GatewayRegistry::class)->has($gateway->adapter);
        $keys = GatewayFormBuilder::keyFields($gateway->adapter, $gateway->getSettings());
        if ($keys !== [] && $this->checksCredentials($gateway->adapter)) {
            $keys[] = Component::make('button', 'gateway-check')->props([
                'label' => 'admin-payment.check.button',
                'variant' => 'secondary',
                'size' => 'small',
                'action' => 'checkGateway',
                'rowId' => $gateway->id,
            ]);
        }

        $cards = [
            Component::make('card', 'gateway-checkout')
                ->props(['title' => 'admin-payment.edit.checkout', 'description' => 'admin-payment.edit.checkout_hint'])
                ->children([
                    GatewayFormBuilder::nameField($gateway->name),
                    ...GatewayFormBuilder::checkoutFields($gateway),
                    GatewayFormBuilder::currencyField($gateway),
                    ...array_filter([GatewayFormBuilder::methodsField($gateway->adapter, $gateway)]),
                ]),
            Component::make('card', 'gateway-keys')
                ->props([
                    'title' => 'admin-payment.edit.keys',
                    'description' => $keys !== [] ? 'admin-payment.edit.keys_hint' : null,
                ])
                ->children(
                    $keys !== []
                        ? $keys
                        : [Component::make('empty-state', 'gateway-no-keys')->props([
                            'icon' => 'sl.linear.key',
                            'title' => 'admin-payment.edit.no_keys',
                            'description' => $hasDriver
                                ? 'admin-payment.edit.no_keys_text'
                                : 'admin-payment.edit.no_driver_keys',
                        ])],
                ),
            Component::make('disclosure', 'gateway-more')
                ->props(['label' => 'admin-payment.more_options', 'hint' => 'admin-payment.wizard.keys.more_hint'])
                ->children(array_values(array_filter([
                    GatewayFormBuilder::amountFields($gateway),
                    GatewayFormBuilder::methodRatesField($gateway->adapter, $gateway),
                ]))),
            Hidden::make('id')->value((string) $gateway->id),
        ];

        $header = Component::make('page-header', 'gateway-header')
            ->props([
                'title' => $gateway->name,
                'description' => __('admin-payment.edit.subtitle', [
                    ':driver' => PaymentProviders::driverName($gateway->adapter),
                    ':status' => __($gateway->enabled ? 'admin-payment.status.on' : 'admin-payment.status.off'),
                ]),
                'icon' => 'sl.linear.card',
            ])
            ->children([
                Component::make('button', 'gateway-toggle')->props([
                    'label' => $gateway->enabled ? 'admin-payment.buttons.disable' : 'admin-payment.buttons.enable',
                    'icon' => 'sl.linear.power',
                    'variant' => $gateway->enabled ? 'secondary' : 'primary',
                    'action' => 'toggleGateway',
                    'rowId' => $gateway->id,
                ]),
                Component::make('button', 'gateway-delete')->props([
                    'label' => 'admin-payment.buttons.delete',
                    'icon' => 'sl.linear.trash-bin-trash',
                    'variant' => 'ghost',
                    'action' => 'deleteGateway',
                    'rowId' => $gateway->id,
                    'confirm' => 'admin-payment.confirms.delete_gateway',
                ]),
            ]);

        $body = [];
        if (!$hasDriver) {
            $body[] = Component::make('alert', 'gateway-no-driver')->props([
                'variant' => 'warning',
                'text' => __('admin-payment.edit.no_driver', [':adapter' => $gateway->adapter]),
            ]);
        } elseif ($gateway->enabled) {
            $body = [...$body, ...$this->notPayableAlert($ctx, $gateway)];
        }
        $body[] = Form::make(self::FORM)
            ->action((string) url('/admin/payment/gateways/' . $gateway->id . '?_action=updateGateway'))
            ->method('post')
            ->fields($cards)
            ->rules(['name' => ['required', 'max:255']]);
        if (\Flute\Admin\Packages\Payment\Support\PaymentCharts::hasPaid(['gateway' => $gateway->adapter])) {
            $body[] = \Flute\Admin\Packages\Payment\Support\PaymentCharts::revenueCard(
                'gateway-volume',
                'admin.chart.metrics.revenue',
                ['gateway' => $gateway->adapter],
            );
        }

        // Form on the left, the URLs to paste into the provider's dashboard
        // beside it — read while filling the keys, not after scrolling past them.
        return Schema::make([
            $back,
            $header,
            Component::make('split', self::BODY)
                ->props(['side' => 'lg', 'sticky' => true])
                ->children([
                    Component::make('stack', 'gateway-edit-main')->props(['gap' => 'lg'])->children($body),
                    Component::make('card', 'gateway-urls')
                        ->props([
                            'title' => 'admin-payment.wizard.keys.urls',
                            'description' => 'admin-payment.wizard.keys.urls_hint',
                        ])
                        ->children([
                            ...GatewayFormBuilder::integrationRows($gateway->adapter),
                            Component::make('link', 'gateway-events')->props([
                                'label' => 'admin-payment.events.of_gateway',
                                'href' => WebhookEventListPage::url(['gateway' => $gateway->adapter]),
                            ]),
                        ]),
                ]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $refresh = static fn(ActionResult $r): ActionResult => $r->reload('gateway-header')->reload(self::BODY);

        return (new ActionRegistry())
            ->register(
                $this->action(
                    'updateGateway',
                    'payment-gateways.update',
                    new UpdateGatewayAction(),
                    static fn(ActionResult $r): ActionResult => $refresh($r->markClean(self::FORM)),
                )->requiresElevation(),
            )
            ->register($this->action('toggleGateway', 'payment-gateways.toggle', new ToggleGatewayAction(), $refresh))
            ->register($this->action(
                'checkGateway',
                'payment-gateways.update',
                new CheckGatewayAction(),
                static fn(ActionResult $r): ActionResult => $r,
            ))
            ->register($this->action(
                'deleteGateway',
                'payment-gateways.delete',
                new DeleteGatewayAction(),
                static fn(ActionResult $r): ActionResult => $r->location((string) url('/admin/payment/gateways')),
            ));
    }

    /**
     * Gated on the gateway of the URL; the posted id must be that same gateway.
     *
     * @param callable(PageContext): ActionResult $handler
     * @param callable(ActionResult): ActionResult $after
     */
    private function action(string $name, string $ability, callable $handler, callable $after): ActionDescriptor
    {
        return ActionDescriptor::make($name)
            ->authorize('admin.payments')
            ->authorizeRecord(fn(PageContext $c): ?object => $this->gateway($c), $ability, 'admin.payments')
            ->handler(static function (PageContext $c) use ($handler, $after): ActionResult {
                if ((int) $c->input('id') !== (int) $c->routeParam('id')) {
                    return ActionResult::make()->toast(__('admin-payment.messages.gateway_not_found'), 'error');
                }
                $result = $handler($c);

                return $result->isOk() ? $after($result) : $result;
            });
    }

    /**
     * A switched-on method players still cannot pay through: no currency, or required keys left empty.
     *
     * @return list<Component>
     */
    private function notPayableAlert(PageContext $ctx, PaymentGateway $gateway): array
    {
        $noCurrency = GatewayFormBuilder::selectedCurrencyIds($gateway) === [];
        $noSiteCurrency = $noCurrency && GatewayFormBuilder::currencyOptions() === [];
        $keysMissing = DriverFields::validate(DriverFields::rules($gateway->adapter), $gateway->getSettings()) !== [];
        if (!$noCurrency && !$keysMissing) {
            return [];
        }

        $reasons = array_filter([
            $noCurrency
                ? __(
                    $noSiteCurrency
                        ? 'admin-payment.not_payable.no_site_currency'
                        : 'admin-payment.not_payable.no_currency',
                )
                : null,
            $keysMissing ? __('admin-payment.not_payable.keys') : null,
        ]);
        $alert = Component::make('alert', 'gateway-not-payable')->props([
            'variant' => 'warning',
            'title' => 'admin-payment.not_payable.title',
            'text' => implode(' ', $reasons),
        ]);
        if ($noSiteCurrency && $ctx->can('admin.currency')) {
            $alert->child(Component::make('button', 'gateway-not-payable-currency')->props([
                'label' => 'admin-payment.not_payable.add_currency',
                'variant' => 'secondary',
                'href' => (string) url('/admin/currency'),
            ]));
        }

        return [$alert];
    }

    private function checksCredentials(string $adapter): bool
    {
        try {
            return app(GatewayRegistry::class)->native($adapter) instanceof ChecksCredentials;
        } catch (Throwable) {
            return false;
        }
    }

    /** Identity from the route, re-fetched server-side. */
    private function gateway(PageContext $ctx): ?PaymentGateway
    {
        $id = (int) $ctx->routeParam('id', '0');

        return $id > 0 ? PaymentGateway::findByPK($id) : null;
    }
}
