<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Payments\Contracts\ChecksCredentials;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Throwable;

/**
 * The wizard's Test step: everything provable without charging anyone (keys, gateway build, live key check, currency, callback URL).
 */
final class GatewayProbe
{
    /** Live checks of one gateway's keys per minute: each is a call to the provider. */
    public const CHECKS_PER_MINUTE = 5;

    private const T = 'admin-payment.wizard.test.';

    /** @return list<array{label: string, status: string, detail?: string}> */
    public function run(PaymentGateway $gateway): array
    {
        $driverOk = app(GatewayRegistry::class)->has($gateway->adapter);
        $settings = $gateway->getSettings();
        $missing = $driverOk ? DriverFields::validate(DriverFields::rules($gateway->adapter), $settings) : [];
        $ready = $driverOk && $missing === [];

        // Staff confirm such a payment by its proof: no keys, no test mode, no notification address to check.
        if (DriverFields::definition($gateway->adapter)?->staffReview === true) {
            return [
                ['label' => self::T . 'driver', 'status' => 'ok'],
                $missing === []
                    ? ['label' => self::T . 'details', 'status' => 'ok']
                    : ['label' => self::T . 'details', 'status' => 'fail', 'detail' => implode(' ', $missing)],
                $this->currencies($gateway),
            ];
        }

        $checks = [
            $driverOk
                ? ['label' => self::T . 'driver', 'status' => 'ok']
                : ['label' => self::T . 'driver', 'status' => 'fail', 'detail' => __(self::T . 'driver_missing')],
            $missing === []
                ? ['label' => self::T . 'keys', 'status' => $driverOk ? 'ok' : 'skip']
                : ['label' => self::T . 'keys', 'status' => 'fail', 'detail' => implode(' ', $missing)],
            $this->builds($gateway, $ready),
            // No live check in the driver: say the keys are unverified instead of an all-green list.
            ...(
                $ready
                    ? [
                        $this->credentials($gateway) ?? [
                            'label' => self::T . 'credentials',
                            'status' => 'skip',
                            'detail' => __(self::T . 'credentials_none'),
                        ],
                    ]
                    : []
            ),
            $this->mode($settings, $gateway),
            $this->currencies($gateway),
            $this->callback($gateway),
        ];

        return $checks;
    }

    /**
     * The driver's own live check of the saved keys.
     *
     * @return ?array{label: string, status: string, detail?: string} null when the driver has none
     */
    public function credentials(PaymentGateway $gateway): ?array
    {
        $registry = app(GatewayRegistry::class);

        try {
            $driver = $registry->native($gateway->adapter);
        } catch (Throwable) {
            $driver = null;
        }

        if (!$driver instanceof ChecksCredentials) {
            return null;
        }

        try {
            throttler()->throttle(
                ['action' => 'admin.payment.gateway_check', (string) $gateway->id],
                self::CHECKS_PER_MINUTE,
                60,
                1,
            );
        } catch (TooManyRequestsException) {
            return [
                'label' => self::T . 'credentials',
                'status' => 'skip',
                'detail' => __('admin-payment.check.too_many'),
            ];
        }

        try {
            $reason = $driver->check($registry->context($gateway));
        } catch (Throwable $e) {
            // Only the class: the message of a failed call may quote the keys.
            logs()->warning('payments.gateway.check_failed', ['gateway' => $gateway->adapter, 'error' => $e::class]);

            return [
                'label' => self::T . 'credentials',
                'status' => 'warn',
                'detail' => __(self::T . 'credentials_unreachable'),
            ];
        }

        if ($reason === null) {
            return [
                'label' => self::T . 'credentials',
                'status' => 'ok',
                'detail' => __(self::T . 'credentials_ok'),
            ];
        }

        return [
            'label' => self::T . 'credentials',
            'status' => 'fail',
            'detail' => $this->withoutSecrets((string) __($reason), $gateway),
        ];
    }

    /** A driver's reason is shown to the admin and logged by nobody; it still must not carry a key. */
    private function withoutSecrets(string $text, PaymentGateway $gateway): string
    {
        $definition = DriverFields::definition($gateway->adapter);
        $settings = $gateway->getSettings();

        foreach ($definition !== null ? DriverFields::secretsOf($definition) : [] as $key) {
            $value = $settings[$key] ?? null;
            if (is_scalar($value) && (string) $value !== '') {
                $text = str_replace((string) $value, '***', $text);
            }
        }

        return $text;
    }

    /** @return array{label: string, status: string, detail?: string} */
    private function builds(PaymentGateway $gateway, bool $ready): array
    {
        if (!$ready) {
            return ['label' => self::T . 'builds', 'status' => 'skip'];
        }

        // A gateway driver builds nothing: its declared settings were just validated.
        if (DriverFields::definition($gateway->adapter) !== null) {
            return ['label' => self::T . 'builds', 'status' => 'ok'];
        }

        $reason = null;
        try {
            $built = payments()->factory()->create($gateway);
        } catch (Throwable $e) {
            $built = null;
            // In debug the factory throws; its cause is the driver's own message (no secrets).
            $reason = $e->getPrevious()?->getMessage() ?? $e->getMessage();
        }

        return (
            $built !== null
                ? ['label' => self::T . 'builds', 'status' => 'ok']
                : [
                    'label' => self::T . 'builds',
                    'status' => 'fail',
                    'detail' => $reason ?? __(self::T . 'builds_failed'),
                ]
        );
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{label: string, status: string, detail?: string}
     */
    private function mode(array $settings, PaymentGateway $gateway): array
    {
        if (app(GatewayRegistry::class)->definition($gateway->adapter)?->keyedTestMode === true) {
            return ['label' => self::T . 'mode', 'status' => 'ok', 'detail' => __(self::T . 'mode_keys')];
        }

        if (!array_key_exists('testMode', $settings)) {
            return ['label' => self::T . 'mode', 'status' => 'skip', 'detail' => __(self::T . 'mode_none')];
        }

        return (
            filter_var($settings['testMode'], FILTER_VALIDATE_BOOLEAN)
                ? ['label' => self::T . 'mode', 'status' => 'ok', 'detail' => __(self::T . 'mode_sandbox')]
                : ['label' => self::T . 'mode', 'status' => 'warn', 'detail' => __(self::T . 'mode_live')]
        );
    }

    /** @return array{label: string, status: string, detail?: string} */
    private function currencies(PaymentGateway $gateway): array
    {
        $codes = [];
        foreach (Currency::findAll() as $currency) {
            if ($currency->hasPayment($gateway)) {
                $codes[] = $currency->code;
            }
        }

        return (
            $codes !== []
                ? ['label' => self::T . 'currency', 'status' => 'ok', 'detail' => implode(', ', $codes)]
                : ['label' => self::T . 'currency', 'status' => 'fail', 'detail' => __(self::T . 'currency_none')]
        );
    }

    /** @return array{label: string, status: string, detail?: string} */
    private function callback(PaymentGateway $gateway): array
    {
        $url = app(GatewayRegistry::class)->webhookUrl($gateway->adapter);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        $public =
            filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            || filter_var($host, FILTER_VALIDATE_IP) === false
            && $host !== 'localhost'
            && !preg_match('/\.(local|localhost|test|internal|lan)$/', $host);

        if (!$public) {
            return [
                'label' => self::T . 'callback',
                'status' => 'warn',
                'detail' => __(self::T . 'callback_private', [
                    ':url' => $url,
                ]),
            ];
        }

        if (!str_starts_with($url, 'https://')) {
            return ['label' => self::T . 'callback', 'status' => 'warn', 'detail' => __(self::T . 'callback_http')];
        }

        return ['label' => self::T . 'callback', 'status' => 'ok', 'detail' => $url];
    }
}
