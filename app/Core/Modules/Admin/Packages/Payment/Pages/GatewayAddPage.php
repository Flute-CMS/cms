<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Pages;

use Flute\Admin\Packages\Payment\Handlers\AddGatewayCurrencyAction;
use Flute\Admin\Packages\Payment\Handlers\AddGatewayKeysAction;
use Flute\Admin\Packages\Payment\Handlers\EnableAddedGatewayAction;
use Flute\Admin\Packages\Payment\Handlers\EnablePaymentModuleAction;
use Flute\Admin\Packages\Payment\Handlers\PickProviderAction;
use Flute\Admin\Packages\Payment\Support\DriverFields;
use Flute\Admin\Packages\Payment\Support\GatewayAddDraft;
use Flute\Admin\Packages\Payment\Support\GatewayCurrencies;
use Flute\Admin\Packages\Payment\Support\GatewayProbe;
use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\Packages\Payment\Support\ProviderPicker;
use Flute\Admin\Packages\Payment\Surfaces\GatewayFormBuilder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\PaymentUrls;

/**
 * Wizard '/admin/payment/gateways/add': provider, currency, keys, test, go live, done; the gateway is saved off at the keys step so the test uses the real config.
 */
final class GatewayAddPage extends Page
{
    private const BASE = '/admin/payment/gateways/add';

    private const W = 'admin-payment.wizard.';

    public const TEST_RESULTS_ID = 'gateway-add-test-results';

    public function title(): ?string
    {
        return self::W . 'title';
    }

    public function permission(): string|array|null
    {
        return 'admin.payments';
    }

    public function schema(PageContext $ctx): Schema
    {
        $draft = GatewayAddDraft::get();
        $step = (string) $ctx->input('step', 'provider');
        $driver = (string) ( $ctx->input('driver') ?: $draft['driver'] ?? '' );
        $gateway = GatewayAddDraft::gateway();

        // Nothing to choose from: the wizard opens on the next question (Back still shows the provider).
        if ($ctx->input('step') === null && $driver === '' && ( $only = ProviderPicker::onlyDriver() ) !== null) {
            [$step, $driver] = ['currency', $only];
        }

        // A step that needs earlier answers falls back to the first missing one.
        if ($step === 'currency' && !GatewayAddDraft::allowsDriver($driver)) {
            $step = 'provider';
        } elseif ($step === 'keys' && ( $draft['currencies'] ?? [] ) === []) {
            $step = GatewayAddDraft::allowsDriver($driver) ? 'currency' : 'provider';
        } elseif (in_array($step, ['test', 'enable'], true) && $gateway === null) {
            $step = 'keys';
        }

        $name = PaymentProviders::driverName($driver);

        [$heading, $lead, $body] = match ($step) {
            'currency' => [self::W . 'currency.title', self::W . 'currency.lead', $this->currencyStep($driver, $draft)],
            'keys' => [
                self::W . ( self::reviewed($driver) ? 'keys.reviewed_title' : 'keys.title' ),
                __(self::W . ( self::reviewed($driver) ? 'keys.reviewed_lead' : 'keys.lead' ), [':name' => $name]),
                $this->keysStep($driver, $gateway),
            ],
            'test' => [self::W . 'test.title', self::W . 'test.lead', $this->testStep($ctx, $gateway)],
            'enable' => [self::W . 'enable.title', self::W . 'enable.lead', $this->enableStep($gateway)],
            'done' => [null, null, $this->doneStep($ctx)],
            default => [self::W . 'provider.title', self::W . 'provider.lead', ProviderPicker::step($ctx)],
        };

        $children = $heading !== null
            ? [Component::make('wizard-heading')->props(['title' => $heading, 'lead' => (string) $lead])]
            : [];

        return Schema::make([
            Component::make('wizard', 'gateway-add')
                ->props([
                    'title' => self::W . 'title',
                    'exitUrl' => (string) url('/admin/payment/gateways'),
                    'current' => $step,
                    'steps' => [
                        [
                            'key' => 'provider',
                            'label' => self::W . 'steps.provider',
                            'href' => self::stepUrl('provider'),
                        ],
                        [
                            'key' => 'currency',
                            'label' => self::W . 'steps.currency',
                            'href' => self::stepUrl('currency'),
                        ],
                        ['key' => 'keys', 'label' => self::W . 'steps.keys', 'href' => self::stepUrl('keys')],
                        ['key' => 'test', 'label' => self::W . 'steps.test', 'href' => self::stepUrl('test')],
                        ['key' => 'enable', 'label' => self::W . 'steps.enable'],
                        ['key' => 'done', 'label' => self::W . 'steps.done'],
                    ],
                ])
                ->children(array_merge($children, $body)),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('addCurrency')
                ->authorize('admin.payments')
                ->handler(AddGatewayCurrencyAction::class),
        );
        // Saves provider credentials — sudo, like the gateway page's save.
        $registry->register(
            ActionDescriptor::make('addKeys')
                ->requiresElevation()
                ->authorize('admin.payments')
                ->handler(AddGatewayKeysAction::class),
        );
        $registry->register(
            ActionDescriptor::make('pickProvider')
                ->authorize('admin.payments')
                ->readOnly()
                ->handler(PickProviderAction::class),
        );
        $registry->register(
            ActionDescriptor::make('enableAdded')
                ->authorize('admin.payments')
                ->handler(EnableAddedGatewayAction::class),
        );
        // Loads module code: same gate as Extensions → Install / Activate.
        $registry->register(
            ActionDescriptor::make('enableProviderModule')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->authorizeRecord(EnablePaymentModuleAction::record(...), 'modules.install', 'admin.boss')
                ->handler(EnablePaymentModuleAction::class),
        );

        return $registry;
    }

    /**
     * @param array<string, mixed> $draft
     * @return list<Form>
     */
    private function currencyStep(string $driver, array $draft): array
    {
        // Only what the provider can charge in: the rest would be refused at checkout.
        $options = array_filter(
            GatewayFormBuilder::currencyOptions(),
            static fn(string $code): bool => GatewayCurrencies::refusal($driver, $code) === null,
        );
        $supported = GatewayFormBuilder::supportedCurrencies($driver);
        $default = GatewayAddDraft::defaultCurrency();
        $selected = array_map('strval', (array) ( $draft['currencies'] ?? [] ));
        if ($selected === [] && count($options) === 1) {
            $selected = [(string) array_key_first($options)];
        } elseif ($selected === [] && ( $match = array_search($default, $options, true) ) !== false) {
            $selected = [(string) $match];
        }

        $create = GatewayFormBuilder::newCurrencyFields($driver, $options === [] ? $default : '');

        $fields = [Hidden::make('driver')->value($driver)];
        if ($supported !== '') {
            $fields[] = Component::make('alert', 'gateway-add-supported')->props([
                'variant' => 'info',
                'text' => $supported,
            ]);
        }
        if ($options === []) {
            // No currency yet: the prerequisite is created right here, prefilled from the site language.
            $fields[] = Component::make('alert')->props(['variant' => 'info', 'text' => self::W . 'currency.none']);
            array_push($fields, ...$create);
        } else {
            $fields[] = Picker::make('currencies', __(self::W . 'currency.pick'))
                ->options($options)
                ->help(__(self::W . 'currency.pick_help'))
                ->value($selected);
            $fields[] = Component::make('disclosure', 'gateway-add-currency-more')
                ->props(['label' => self::W . 'currency.add_another'])
                ->children($create);
        }
        $fields[] = $this->footer(self::stepUrl('provider'));

        return [
            Form::make('gateway-add-currency')
                ->action(self::actionUrl('addCurrency'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields($fields),
        ];
    }

    private static function reviewed(string $driver): bool
    {
        return DriverFields::definition($driver)?->staffReview === true;
    }

    /** @return list<Component> */
    private function keysStep(string $driver, ?PaymentGateway $gateway): array
    {
        $own = $gateway !== null && $gateway->adapter === $driver ? $gateway : null;
        $name = PaymentProviders::driverName($driver);
        // A first connection starts in the sandbox when the provider has one.
        $sandbox = array_key_exists('testMode', DriverFields::rules($driver)) ? ['testMode' => true] : [];
        $keys = GatewayFormBuilder::keyFields($driver, $own?->getSettings() ?? $sandbox, warnTestMode: false);

        $reviewed = self::reviewed($driver);
        $fields = [
            // The address comes first: some providers hand out a signing secret only once it is registered.
            ...(
                $reviewed
                    ? [Component::make('alert')->props([
                        'variant' => 'info',
                        'text' => __(self::W . 'keys.reviewed_where', [':name' => $name]),
                    ])]
                    : [
                        Component::make('card', 'gateway-add-urls')
                            ->props(['title' => self::W . 'keys.urls', 'description' => self::W . 'keys.urls_hint'])
                            ->children(GatewayFormBuilder::integrationRows($driver)),
                    ]
            ),
            ...$keys,
            // Prefilled with the provider's name: tucked away so the keys and the address stay the whole step.
            Component::make('disclosure', 'gateway-add-more')
                ->props(['label' => 'admin-payment.more_options', 'hint' => self::W . 'keys.more_hint'])
                ->children(array_values(array_filter([
                    GatewayFormBuilder::nameField($own->name ?? $name),
                    GatewayFormBuilder::methodsField($driver, $own),
                    ...GatewayFormBuilder::checkoutFields($own),
                    GatewayFormBuilder::amountFields($own),
                    GatewayFormBuilder::methodRatesField($driver, $own),
                ]))),
            $this->footer(self::stepUrl('currency'), self::W . 'keys.submit'),
        ];

        return [
            Form::make('gateway-add-keys')
                ->action(self::actionUrl('addKeys'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields($fields)
                ->rules(['name' => ['required', 'max:255']]),
        ];
    }

    /** @return list<Component> */
    private function testStep(PageContext $ctx, PaymentGateway $gateway): array
    {
        $retry = self::stepUrl('test');

        if ($ctx->input('_fragment') === self::TEST_RESULTS_ID) {
            session()->close();
            $checks = Component::make('wizard-checks', self::TEST_RESULTS_ID)->props([
                'checks' => ( new GatewayProbe() )->run($gateway),
                'retry' => $retry,
            ]);
        } else {
            $checks = Component::make('wizard-checks', self::TEST_RESULTS_ID)->props([
                'url' => $retry . '&_fragment=' . self::TEST_RESULTS_ID,
            ]);
        }

        return [
            $checks,
            Component::make('alert')->props(['variant' => 'info', 'text' => self::W . 'test.hint']),
            Component::make('wizard-footer', 'gateway-add-test-footer')->props([
                'back' => self::stepUrl('keys'),
                'href' => self::stepUrl('enable'),
            ]),
        ];
    }

    /** @return list<Component> */
    private function enableStep(PaymentGateway $gateway): array
    {
        $codes = [];
        foreach (Currency::findAll() as $currency) {
            if ($currency->hasPayment($gateway)) {
                $codes[] = $currency->code;
            }
        }

        return [
            Component::make('fact-list', 'gateway-add-summary')->props([
                'items' => [
                    ['label' => 'admin-payment.fields.name.label', 'value' => $gateway->name],
                    [
                        'label' => 'admin-payment.fields.payment_system.label',
                        'value' => PaymentProviders::driverName($gateway->adapter),
                    ],
                    ['label' => 'admin-payment.fields.currencies.title', 'value' => implode(', ', $codes)],
                    ['label' => self::W . 'enable.shown_on', 'value' => PaymentUrls::topUp()],
                ],
            ]),
            Form::make('gateway-add-enable')
                ->action(self::actionUrl('enableAdded'))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Component::make('wizard-footer', 'gateway-add-enable-footer')->props([
                        'back' => self::stepUrl('test'),
                        'label' => self::W . 'enable.submit',
                        'secondary' => [
                            'label' => self::W . 'enable.later',
                            'href' => self::stepUrl('done') . '&id=' . $gateway->id,
                        ],
                    ]),
                ]),
        ];
    }

    /** @return list<Component> */
    private function doneStep(PageContext $ctx): array
    {
        $gateway = PaymentGateway::findByPK((int) $ctx->input('id'));
        if ($gateway === null) {
            return [Component::make('alert')->props([
                'variant' => 'warning',
                'text' => 'admin-payment.messages.gateway_not_found',
            ])];
        }

        GatewayAddDraft::clear();

        return [
            Component::make('wizard-done', 'gateway-add-done')
                ->props([
                    'tone' => $gateway->enabled ? 'success' : 'warning',
                    'title' => __(self::W . ( $gateway->enabled ? 'done.live' : 'done.off' ), [
                        ':name' => $gateway->name,
                    ]),
                    'text' => self::W . match (true) {
                        !$gateway->enabled => 'done.off_text',
                        filter_var($gateway->getSettings()['testMode'] ?? false, FILTER_VALIDATE_BOOLEAN)
                            => 'done.test_text',
                        default => 'done.live_text',
                    },
                ])
                ->children([
                    // A test payment needs the gateway on; while it is off, its page (where it is switched on) leads.
                    ...(
                        $gateway->enabled
                            ? [Component::make('button', 'gateway-add-try')->props([
                                'label' => self::W . 'done.try',
                                'variant' => 'primary',
                                'icon' => 'sl.linear.card-send',
                                'href' => PaymentUrls::topUp(),
                                'target' => '_blank',
                            ])]
                            : []
                    ),
                    Component::make('button', 'gateway-add-open')->props([
                        'label' => self::W . 'done.open',
                        'variant' => $gateway->enabled ? 'secondary' : 'primary',
                        'href' => (string) url('/admin/payment/gateways/' . $gateway->id),
                    ]),
                    Component::make('button', 'gateway-add-another')->props([
                        'label' => self::W . 'done.another',
                        'variant' => 'ghost',
                        'icon' => 'sl.linear.add-circle',
                        'href' => self::stepUrl('provider'),
                    ]),
                ]),
        ];
    }

    private function footer(string $back, string $label = 'admin.wizard.continue'): Component
    {
        return Component::make('wizard-footer')->props(['back' => $back, 'label' => $label]);
    }

    public static function actionUrl(string $action): string
    {
        return (string) url(self::BASE . '?_action=' . $action);
    }

    public static function stepUrl(string $step): string
    {
        return (string) url(self::BASE . '?step=' . $step);
    }
}
