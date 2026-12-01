<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\AbstractCodeGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayIntake;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\FileLockService;
use Throwable;

/**
 * A prepaid code typed by the signed-in payer: the gateway says its worth, and an invoice of that sum is credited.
 * One code is one invoice: the invoice keeps the code's hash as its external id, so a repeat finds it.
 */
final class CodeRedemption
{
    // ponytail: fixed limit per account, a setting when an owner needs another.
    public const ATTEMPTS_PER_HOUR = 10;

    private const TABLE = 'payment_redeemed_codes';

    public function __construct(
        private readonly GatewayRegistry $registry,
        private readonly GatewayIntake $intake,
        private readonly InvoiceStates $states,
    ) {
    }

    public static function pageUrl(string $gatewayId): string
    {
        return url('/lk/code/' . rawurlencode($gatewayId))->get();
    }

    /** The driver of an enabled code gateway, or null. */
    public function driver(?PaymentGateway $gateway): ?AbstractCodeGateway
    {
        $driver = $gateway instanceof PaymentGateway && $gateway->enabled
            ? $this->registry->native((string) $gateway->adapter)
            : null;

        return $driver instanceof AbstractCodeGateway ? $driver : null;
    }

    /**
     * Why a code gateway may not take codes (or be switched on): a fee — the gateway reports the whole sum
     * it took, so every code would fail the amount check — or a code currency not bound to the gateway.
     * Null for a gateway that may run and for any other gateway.
     */
    public function refusal(PaymentGateway $gateway): ?string
    {
        $driver = $this->registry->native((string) $gateway->adapter);
        if (!$driver instanceof AbstractCodeGateway) {
            return null;
        }

        if ($gateway->fee > 0) {
            return __('lk_code.config_fee');
        }

        $code = $driver->codeCurrency($this->registry->context($gateway));
        $currency = Currency::findOne(['code' => $code]);

        return (
            $currency instanceof Currency && $currency->hasPayment($gateway)
                ? null
                : __('lk_code.config_currency', ['currency' => $code])
        );
    }

    /**
     * @return PaymentInvoice the credited invoice
     * @throws PaymentException a message for the payer: limit, format, a used or refused code, a credit that failed
     */
    public function redeem(PaymentGateway $gateway, string $typed): PaymentInvoice
    {
        $driver = $this->driver($gateway);
        $userId = (int) user()->getCurrentUser()?->id;

        if ($driver === null || $userId === 0) {
            throw new PaymentException(__('lk_code.closed'));
        }

        // Checked before the gateway is asked: a code it takes must always have an invoice to credit.
        $refusal = $this->refusal($gateway);
        if ($refusal !== null) {
            logs()->warning('payments.code.misconfigured', ['gateway' => $gateway->adapter]);

            throw new PaymentException(__('lk_code.closed'));
        }
        $currency = $driver->codeCurrency($this->registry->context($gateway));

        try {
            throttler()->throttle(['payments.code', $userId], self::ATTEMPTS_PER_HOUR, 3600, force: true);
        } catch (TooManyRequestsException) {
            throw new PaymentException(__('lk_code.too_many'));
        }

        $code = (string) preg_replace('/\s+/u', '', $typed);
        if (preg_match('/^[A-Za-z0-9_-]{3,64}$/', $code) !== 1) {
            throw new PaymentException(__('lk_code.bad_format'));
        }

        $adapter = (string) $gateway->adapter;
        // Codes are compared without case: «abc» and «ABC» are one code, credited once.
        $hash = hash('sha256', strtoupper($code));
        $key = 'code:' . $hash;
        $lock = FileLockService::acquireLockWithWait(storage_path(
            'app/locks/payment-code-' . sha1($adapter . $hash) . '.lock',
        ));
        if ($lock === false) {
            throw new PaymentException(__('lk_code.busy'));
        }

        try {
            $invoice = $this->invoiceOf($adapter, $hash, $key);

            if ($invoice instanceof PaymentInvoice && $invoice->isPaid) {
                $this->audit('payment.code.repeated', $adapter, $invoice->transactionId);

                throw new PaymentException(__('lk_code.used'));
            }

            if ($invoice instanceof PaymentInvoice) {
                // A credit that failed after the gateway took the code: finish it, never ask again.
                $money = Money::ofMajor($invoice->originalAmount, $invoice->currency->code ?? '');
            } else {
                // The unique (gateway, hash) row holds the code on every host; a held code is never asked twice.
                if (!$this->claim($adapter, $hash)) {
                    $this->audit('payment.code.repeated', $adapter, null);

                    throw new PaymentException(__('lk_code.used'));
                }

                try {
                    $money = $this->ask($driver, $gateway, $code);
                } catch (Throwable $e) {
                    db()->delete(self::TABLE, ['gateway' => $adapter, 'code_hash' => $hash])->run();

                    if (!$e instanceof PaymentException) {
                        logs()->error('payments.code.driver_failed', ['gateway' => $adapter, 'error' => $e::class]);
                        $this->audit('payment.code.not_credited', $adapter, null, ['reason' => 'driver_error']);
                    }

                    throw $e;
                }

                if ($money->currency !== $currency) {
                    // A driver bug: the code is taken, so the claim stays and an admin credits it by hand.
                    logs()->critical('payments.code.currency_changed', ['gateway' => $adapter]);
                    $this->audit('payment.code.not_credited', $adapter, null, [
                        'amount' => $money->decimal(),
                        'currency' => $money->currency,
                    ]);

                    throw new PaymentException(__('lk_code.delayed'));
                }

                $invoice = $this->open($adapter, $money, $key);
                db()->update(
                    self::TABLE,
                    ['transaction_id' => $invoice->transactionId],
                    ['gateway' => $adapter, 'code_hash' => $hash],
                )->run();
            }

            $outcome = $this->intake->apply(
                GatewayEvent::paid($invoice->transactionId, $money, $key, $key),
                $adapter,
                'code',
            );
        } finally {
            FileLockService::releaseLock($lock);
        }

        if ($outcome->status !== OutcomeStatus::Accepted && $outcome->status !== OutcomeStatus::Duplicate) {
            logs()->error('payments.code.not_credited', ['gateway' => $adapter, 'reason' => $outcome->reason]);
            $this->audit('payment.code.not_credited', $adapter, $invoice->transactionId, [
                'reason' => $outcome->reason,
            ]);

            throw new PaymentException(__('lk_code.delayed'));
        }

        $this->audit('payment.code.redeemed', $adapter, $invoice->transactionId, [
            'amount' => $money->decimal(),
            'currency' => $money->currency,
        ]);

        return $invoice;
    }

    /** The invoice opened for this code: by its claim row, else by the invoice's external id. */
    private function invoiceOf(string $adapter, string $hash, string $key): ?PaymentInvoice
    {
        $row = db()
            ->select('transaction_id')
            ->from(self::TABLE)
            ->where('gateway', $adapter)
            ->where('code_hash', $hash)
            ->fetchAll();
        $tx = $row[0]['transaction_id'] ?? null;

        return (
            is_string($tx) && $tx !== ''
                ? PaymentInvoice::findOne(['transactionId' => $tx])
                : PaymentInvoice::findOne(['gateway' => $adapter, 'externalId' => $key])
        );
    }

    /** False when the pair exists already: another request (or a crash after the gateway answered) holds the code. */
    private function claim(string $adapter, string $hash): bool
    {
        try {
            db()
                ->insert(self::TABLE)
                ->values([
                    'gateway' => $adapter,
                    'code_hash' => $hash,
                    'transaction_id' => null,
                    'created_at' => date('Y-m-d H:i:s'),
                ])
                ->run();

            return true;
        } catch (ConstrainException) {
            return false;
        }
    }

    private function ask(AbstractCodeGateway $driver, PaymentGateway $gateway, string $code): Money
    {
        try {
            return $driver->redeem($code, $this->registry->context($gateway));
        } catch (GatewayException $e) {
            $this->audit('payment.code.refused', (string) $gateway->adapter, null);

            throw new PaymentException($e->getMessage());
        }
    }

    /** The gateway has taken the code: from here a failure leaves an invoice an admin can credit by hand. */
    private function open(string $adapter, Money $money, string $key): PaymentInvoice
    {
        try {
            $invoice = payments()
                ->processor()
                ->createInvoice(
                    $adapter,
                    // The processor takes a number; the decimal has at most the currency's own places.
                    (float) $money->decimal(),
                    null,
                    $money->currency,
                );
        } catch (PaymentException $e) {
            logs()->critical('payments.code.invoice_refused', [
                'gateway' => $adapter,
                'currency' => $money->currency,
                'error' => $e->getMessage(),
            ]);
            $this->audit('payment.code.not_credited', $adapter, null, [
                'amount' => $money->decimal(),
                'currency' => $money->currency,
            ]);

            throw new PaymentException(__('lk_code.delayed'));
        }

        $this->states->pending($invoice->id, $key);
        $invoice->externalId = $key;

        return $invoice;
    }

    /** @param array<string, string|null> $payload */
    private function audit(string $action, string $adapter, ?string $transactionId, array $payload = []): void
    {
        app(AuditLogService::class)->record($action, 'payment.invoice', $transactionId, ['gateway' => $adapter]
        + $payload);
    }
}
