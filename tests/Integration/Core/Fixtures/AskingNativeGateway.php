<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Modules\Payments\Contracts\AnswersGatewayCalls;
use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Gateway\AbstractGatewayDriver;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayDesk;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\PaymentRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A gateway that asks the site: JSON `{token, method: check|reserve|confirm|recall, id, tx, amount}`.
 * A wrong token is answered `{"error": "auth"}` with 200, as such gateways expect.
 */
final class AskingNativeGateway extends AbstractGatewayDriver implements AnswersGatewayCalls
{
    public function definition(): GatewayDefinition
    {
        return GatewayDefinition::make('AskingNative')->fields(Field::secret('token')->required());
    }

    public function start(PaymentRequest $payment, GatewayContext $ctx): Checkout
    {
        return Checkout::redirect('https://ask.example.test/?o=' . $payment->transactionId);
    }

    public function parse(Notification $notification, GatewayContext $ctx): ?GatewayEvent
    {
        throw new InvalidNotification('This gateway asks; it does not notify');
    }

    public function answer(Notification $notification, GatewayContext $ctx, GatewayDesk $desk): Response
    {
        $call = $notification->json();

        if (!hash_equals($ctx->settings->string('token'), (string) ( $call['token'] ?? '' ))) {
            $desk->refuse();

            return new JsonResponse(['error' => 'auth']);
        }

        $id = (string) ( $call['id'] ?? '' );
        $invoice = $desk->invoice((string) ( $call['tx'] ?? '' ));

        return new JsonResponse(match ($call['method'] ?? null) {
            'check' => $invoice === null
                ? ['error' => 'not_found']
                : [
                    'amount' => $invoice->amount->decimal(),
                    'paid' => $invoice->paid,
                ],
            'reserve' => $invoice === null
                ? ['error' => 'not_found']
                : [
                    'created' => $desk->remember($id, $invoice->transactionId, 'reserved', [
                        'time' => 1000,
                    ])->data['time'],
                ],
            'confirm' => ( static function () use ($desk, $id): array {
                $known = $desk->find($id);
                if ($known === null) {
                    return ['error' => 'unknown'];
                }

                $outcome = $desk->apply(GatewayEvent::paid(
                    $known->transactionId,
                    Money::ofMajor((string) ( $known->data['amount'] ?? '100.00' ), 'RUB'),
                    'confirm:' . $id,
                ));
                $desk->remember($id, $known->transactionId, 'confirmed', $known->data + ['confirmed' => 2000]);

                return ['outcome' => $outcome->status->value];
            } )(),
            'recall' => array_map(static fn($t): array => [
                $t->externalId,
                $t->state,
                $t->data,
            ], $desk->transactionsOf((string) ( $call['tx'] ?? '' ))),
            default => throw new InvalidNotification('Unknown method'),
        });
    }
}
