<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Wire;

use Cycle\Database\Injection\Fragment;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\PaymentMethod;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
use Flute\Core\Modules\Payments\Review\TransferReviews;
use Flute\Core\Modules\Payments\Services\CodeRedemption;
use Flute\Core\Support\RequestMemo;
use Illuminate\View\View as IlluminateView;
use Throwable;

/**
 * Initial render data for the top-up form: a one-shot, read-only snapshot; interactions go through {@see PaymentWireSurface} actions.
 * Kept in sync with {@see PaymentAmountResolver::build()} (same cache key, same DB facts).
 */
final class PaymentFormPresenter
{
    public function build(bool $isModal): array
    {
        [$currencies, $exchangeRates, $minimumAmounts, $gatewaysByCurrency, $presets] =
            $this->loadCurrenciesAndGateways();

        $currency = $currencies[0] ?? null;
        $gateway = null;
        if ($currency !== null && isset($gatewaysByCurrency[$currency])) {
            $gateway = array_key_first($gatewaysByCurrency[$currency]);
        }

        $viewName = $isModal
            ? 'flute::components.payments.payment-form-modal'
            : 'flute::components.payments.payment-form';

        return [
            'viewName' => $viewName,
            'isModal' => $isModal,
            'gateway' => $gateway,
            'currency' => $currency,
            'agree' => false,
            'currencies' => $currencies,
            'currencyExchangeRates' => $exchangeRates,
            'currencyMinimumAmounts' => $minimumAmounts,
            'currencyGateways' => $gatewaysByCurrency,
            'currencyPresets' => $presets,
            'gatewayFields' => $this->collectAllGatewayFields($viewName, $gatewaysByCurrency),
            // A guest names whose balance to top up; without these the window reads "not configured".
            'recipientTargets' => user()->isLoggedIn() ? [] : app(PaymentRecipients::class)->forView(),
        ];
    }

    private function loadCurrenciesAndGateways(): array
    {
        $currencyCodes = [];
        $exchangeRates = [];
        $minimumAmounts = [];
        $gatewaysByCurrency = [];
        $presets = [];

        $currencies = cache()->callback('flute.currencies', static fn() => Currency::findAll(), 3600);
        // The owner may keep the window in the site's first currency only.
        if (!config('lk.currency_select', true)) {
            $currencies = array_slice(
                array_values(is_array($currencies) ? $currencies : iterator_to_array($currencies)),
                0,
                1,
            );
        }
        $codes = app(CodeRedemption::class);
        $checkout = app(GatewayCheckout::class);
        $registry = app(GatewayRegistry::class);
        $transfers = app(TransferReviews::class);
        $quick = self::quickAmounts();
        $widgets = [];

        foreach ($currencies as $currency) {
            $code = $currency->code;
            $currencyCodes[] = $code;
            $exchangeRates[$code] = $currency->exchange_rate;
            $minimumAmounts[$code] = $currency->minimum_value;

            $currencyPresets = $currency->getPresetAmounts() ?: $quick;
            if ($currencyPresets !== []) {
                $presets[$code] = $currencyPresets;
            }

            foreach ($currency->paymentGateways as $gateway) {
                if ($gateway->enabled === false) {
                    continue;
                }

                $codePage = $codes->driver($gateway) !== null ? CodeRedemption::pageUrl($gateway->adapter) : null;
                $widget = $widgets[$gateway->adapter] ??= $checkout->opensWidget($gateway);
                $gatewaysByCurrency[$code][$gateway->adapter] = [
                    'name' => $gateway->name,
                    'position' => $gateway->position,
                    'image' => $registry->imageUrl($gateway),
                    'description' => $gateway->description ?? '',
                    'fee' => $gateway->fee ?? 0,
                    'bonus' => $gateway->bonus ?? 0,
                    'minimum_amount' => $gateway->minimumAmount,
                    // A code gateway names the sum itself: the window sends the payer to its code page.
                    'code' => $codePage,
                    // The sum is what the gateway values after the payment; the form's amount is the least.
                    'open' => GatewayRegistry::opensAmount($gateway->adapter),
                    // Each method the owner turned on is its own button; none — one button for the gateway.
                    'methods' => self::methods($gateway, $code),
                    'widget' => $widget,
                    'kind' => match (true) {
                        $codePage !== null => 'code',
                        $widget => 'widget',
                        $transfers->reviewed($gateway->adapter) => 'transfer',
                        default => 'page',
                    },
                ];
            }

            if (isset($gatewaysByCurrency[$code])) {
                $gatewaysByCurrency[$code] = self::ordered($gatewaysByCurrency[$code]);
            }
        }

        return [$currencyCodes, $exchangeRates, $minimumAmounts, $gatewaysByCurrency, $presets];
    }

    /** @return list<float> */
    public static function quickAmounts(): array
    {
        $amounts = config('lk.quick_amounts', [100, 300, 500, 1000, 2500]);

        return array_values(array_filter(
            array_map(
                static fn(mixed $v): float => is_numeric($v) ? (float) $v : 0.0,
                is_array($amounts) ? $amounts : [],
            ),
            static fn(float $v): bool => $v > 0,
        ));
    }

    /**
     * `lk.methods_order`: site — as placed on the gateways page, else as added; fee — cheapest first;
     * popular — most paid invoices in the last 90 days first.
     *
     * @param array<string, array<string, mixed>> $gateways
     * @return array<string, array<string, mixed>>
     */
    private static function ordered(array $gateways): array
    {
        $order = (string) config('lk.methods_order', 'site');
        if (count($gateways) < 2) {
            return $gateways;
        }

        $counts = $order === 'popular' ? self::paidCounts() : [];
        $weight = match ($order) {
            'popular' => static fn(string $adapter): float => -( $counts[$adapter] ?? 0 ),
            'fee' => static fn(string $adapter, array $gw): float => (float) ( $gw['fee'] ?? 0 ),
            // Placed by hand on the gateways page; 0 — never placed, after the placed ones.
            default => static fn(string $adapter, array $gw): float => (float) ( $gw['position'] ?: PHP_INT_MAX ),
        };
        $keys = array_keys($gateways);
        $position = array_flip($keys);
        usort(
            $keys,
            static fn(string $a, string $b): int => (
                [$weight($a, $gateways[$a]), $position[$a]] <=> [$weight($b, $gateways[$b]), $position[$b]]
            ),
        );

        return array_combine($keys, array_map(static fn(string $k): array => $gateways[$k], $keys));
    }

    /** @return array<string, int> paid invoices per gateway, last 90 days */
    private static function paidCounts(): array
    {
        return cache()->callback(
            'flute.payments.popular',
            static function (): array {
                try {
                    $rows = db()
                        ->select('gateway', new Fragment('COUNT(*) AS total'))
                        ->from('payment_invoices')
                        ->where('is_paid', true)
                        ->where('paid_at', '>', new \DateTimeImmutable('-90 days'))
                        ->groupBy('gateway')
                        ->fetchAll();
                } catch (Throwable) {
                    return [];
                }

                return array_column(
                    array_map(static fn(array $r): array => [(string) $r['gateway'], (int) $r['total']], $rows),
                    1,
                    0,
                );
            },
            3600,
        );
    }

    /** @return array<string, array{name: string, icon: ?string, min: ?string, max: ?string, fee: float, bonus: float}> */
    public static function methods(PaymentGateway $gateway, string $currency): array
    {
        // Asked once per gateway and request, not per currency: every lookup walks all registered drivers.
        $resolved = RequestMemo::remember(
            'payments.methods',
            $gateway->adapter . "\0" . json_encode($gateway->methods),
            static fn(): array => array_map(static fn(PaymentMethod $method): array => [
                'method' => $method,
                'icon' => $method->icon !== null
                    ? app(GatewayRegistry::class)->fileUrl($gateway->adapter, $method->icon)
                    : null,
            ], PaymentMethods::enabled($gateway)),
        );

        $out = [];
        foreach ($resolved as ['method' => $method, 'icon' => $icon]) {
            if ($method->supportsCurrency($currency)) {
                $out[$method->id] =
                    [
                        'name' => (string) __($method->name),
                        'icon' => $icon,
                        'min' => $method->min,
                        'max' => $method->max,
                    ] + PaymentMethods::rates($gateway, $method->id);
            }
        }

        return $out;
    }

    /**
     * Triggers each gateway's View::composer on the payment form view to pre-render its additionalFields, keyed by adapter.
     */
    private function collectAllGatewayFields(string $viewName, array $gatewaysByCurrency): array
    {
        $fields = [];
        $seen = [];

        foreach ($gatewaysByCurrency as $gateways) {
            foreach ($gateways as $adapter => $data) {
                if (isset($seen[$adapter])) {
                    continue;
                }
                $seen[$adapter] = true;

                try {
                    $probe = view()->make($viewName, ['gateway' => $adapter]);
                    if (!$probe instanceof IlluminateView) {
                        continue;
                    }
                    $probe->getFactory()->callComposer($probe);

                    $html = $probe->getData()['additionalFields'] ?? null;
                    if ($html) {
                        $fields[$adapter] = $html;
                    }
                } catch (Throwable $e) {
                    logs()->warning($e);
                }
            }
        }

        return $fields;
    }
}
