<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Review;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Gateway\AbstractGatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Flute\Core\Modules\Payments\Gateway\ProofReview;
use Flute\Core\Modules\Payments\Services\Minor;
use InvalidArgumentException;

/**
 * Top-up by transfer to the site owner's details, for a site with no merchant account; nothing ever calls back, staff credit.
 */
final class TransferGateway extends AbstractGatewayDriver
{
    public const ID = 'ManualTransfer';

    public const KINDS = ['card', 'sbp', 'wallet', 'crypto', 'other'];

    private const DEFAULTS = [
        'pay_minutes' => 30,
        'max_open' => 1,
        'per_day' => 5,
        'max_file_mb' => 5,
        'review_hours' => 2,
        'proof_days' => 90,
    ];

    public function definition(): GatewayDefinition
    {
        $kinds = [];
        foreach (self::KINDS as $kind) {
            $kinds[$kind] = 'lk.transfer.kinds.' . $kind;
        }

        return GatewayDefinition::make(self::ID)
            ->name('lk.transfer.name')
            ->i18n('lk.transfer')
            ->logo('Resources/transfer.svg')
            ->anyCurrency()
            ->withoutTestMode()
            ->reviewedByStaff()
            ->fields(
                Field::rows('methods', [
                    ['key' => 'kind', 'label' => 'lk.transfer.columns.kind', 'type' => 'select', 'options' => $kinds],
                    ['key' => 'bank', 'label' => 'lk.transfer.columns.bank', 'type' => 'text', 'maxlength' => 64],
                    [
                        'key' => 'details',
                        'width' => 4,
                        'label' => 'lk.transfer.columns.details',
                        'type' => 'text',
                        'required' => true,
                        'maxlength' => 128,
                    ],
                    [
                        'key' => 'holder',
                        'label' => 'lk.transfer.columns.holder',
                        'type' => 'text',
                        'width' => 3,
                        'maxlength' => 96,
                    ],
                    ['key' => 'min', 'label' => 'lk.transfer.columns.min', 'type' => 'number', 'min' => 0],
                    ['key' => 'max', 'label' => 'lk.transfer.columns.max', 'type' => 'number', 'min' => 0],
                ])->required(),
                Field::text('instructions')->rules('max-str-len:500'),
                Field::number('pay_minutes')->default(self::DEFAULTS['pay_minutes'])->rules('min:5', 'max:1440'),
                Field::toggle('tail')->default(true),
                Field::number('max_open')->default(self::DEFAULTS['max_open'])->rules('min:1', 'max:20'),
                Field::number('per_day')->default(self::DEFAULTS['per_day'])->rules('min:1', 'max:100'),
                Field::number('max_file_mb')->default(self::DEFAULTS['max_file_mb'])->rules('min:1', 'max:20'),
                Field::toggle('members_only')->default(true),
                Field::number('review_hours')->default(self::DEFAULTS['review_hours'])->rules('min:1', 'max:168'),
                Field::number('proof_days')->default(self::DEFAULTS['proof_days'])->rules('min:1', 'max:3650'),
            );
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        $settings = $ctx->settings;
        if (!$payment->signedIn && $settings->bool('members_only', true)) {
            throw new GatewayException(__('lk.transfer.sign_in'));
        }

        $methods = self::methodsFor($settings->rows('methods'), $payment->amount);
        if ($methods === []) {
            throw new GatewayException(__('lk.transfer.no_method'));
        }

        $lines = [];
        foreach ($methods as $method) {
            $bank = trim((string) ( $method['bank'] ?? '' ));
            $label = __('lk.transfer.kinds.' . ( $method['kind'] ?? 'other' )) . ( $bank !== '' ? ' · ' . $bank : '' );
            $lines[] = ['label' => $label, 'value' => (string) $method['details'], 'copy' => true];
            $holder = trim((string) ( $method['holder'] ?? '' ));
            if ($holder !== '') {
                $lines[] = ['label' => __('lk.transfer.holder'), 'value' => $holder];
            }
        }
        $note = trim($settings->string('instructions'));
        if ($note !== '') {
            $lines[] = ['label' => __('lk.transfer.instructions'), 'value' => $note];
        }

        return Checkout::instructions($lines)->review(
            new ProofReview(
                $payment->amount,
                $settings->bool('tail', true),
                $settings->int('pay_minutes', self::DEFAULTS['pay_minutes']),
                $settings->int('max_file_mb', self::DEFAULTS['max_file_mb']),
                $settings->int('max_open', self::DEFAULTS['max_open']),
                $settings->int('per_day', self::DEFAULTS['per_day']),
                $settings->int('review_hours', self::DEFAULTS['review_hours']),
                $settings->int('proof_days', self::DEFAULTS['proof_days']),
            ),
        );
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        // Nobody may report a transfer paid from outside: only staff credit it.
        throw new InvalidNotification('Transfers are confirmed by staff only');
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>> methods whose min/max (major units) admit the amount
     */
    public static function methodsFor(array $rows, Money $amount): array
    {
        // A bound typed finer than the currency (100.555 RUB) is rounded to it; one that is no amount is no bound.
        $minor = static function (mixed $major) use ($amount): ?int {
            try {
                return is_numeric($major) && (float) $major > 0
                    ? Minor::of((float) $major, Money::places($amount->currency))
                    : null;
            } catch (InvalidArgumentException) {
                return null;
            }
        };

        return array_values(array_filter($rows, static function (array $row) use ($amount, $minor): bool {
            if (trim((string) ( $row['details'] ?? '' )) === '') {
                return false;
            }
            $min = $minor($row['min'] ?? null);
            $max = $minor($row['max'] ?? null);

            return ( $min === null || $amount->minor >= $min ) && ( $max === null || $amount->minor <= $max );
        }));
    }
}
