<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Modules\Payments\Contracts\AnswersGatewayCalls;
use Flute\Core\Modules\Payments\Enums\PaymentReversalType;
use Flute\Core\Modules\Payments\Events\PaymentFailedEvent;
use Flute\Core\Modules\Payments\Exceptions\InvalidNotification;
use Flute\Core\Modules\Payments\Exceptions\InvoiceAlreadyPaidException;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\RetryLater;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\EventJournal;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayDesk;
use Flute\Core\Modules\Payments\Gateway\GatewayEvent;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Gateway\Notification;
use Flute\Core\Modules\Payments\Gateway\NotificationKind;
use Flute\Core\Modules\Payments\Gateway\OutcomeStatus;
use Flute\Core\Modules\Payments\Gateway\WebhookOutcome;
use Flute\Core\Modules\Payments\Services\InvoiceStates;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\FakeNativeGateway;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\RecordingProcessor;
use Flute\Tests\Unit\CoreModules\Payments\Gateway\Fixtures\TestableIntake;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

require_once __DIR__ . '/Fixtures/helpers.php';

/**
 * The money rules of the notification path, with the credit and reversal services replaced by a recorder.
 */
final class GatewayIntakeTest extends FluteTestCase
{
    private const SECRET = 's3cr3t-key';
    private const ID = 'FakeNative';
    private const TX = 'tx_100';

    private FakeNativeGateway $driver;

    private RecordingProcessor $processor;

    private EventDispatcher $events;

    private TestableIntake $intake;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driver = new FakeNativeGateway();
        $this->processor = new RecordingProcessor();
        $this->events = new EventDispatcher();

        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);

        $this->intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );

        $gateway = new PaymentGateway();
        $gateway->adapter = self::ID;
        $gateway->enabled = true;
        $gateway->additional = (string) json_encode(['secret' => self::SECRET]);
        $this->intake->gateway = $gateway;
    }

    public function test_paid_notification_reaches_the_credit_path_and_is_answered_in_the_gateway_format(): void
    {
        $response = $this->deliver($this->signed('42.00'));

        self::assertSame([[self::TX, 42.0, self::ID, null]], $this->processor->credits);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('YES', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame([], $this->intake->throttled);
    }

    public function test_money_amount_carries_its_currency_to_the_credit_path(): void
    {
        $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(
            self::TX,
            Money::ofMinor(4250, 'usd'),
            'evt_1',
        );

        $this->deliver($this->signed('42.50'));

        self::assertSame([[self::TX, 42.5, self::ID, 'USD']], $this->processor->credits);
    }

    public function test_zero_decimal_currency_is_not_divided_by_one_hundred(): void
    {
        $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(self::TX, Money::ofMinor(500, 'JPY'));

        $this->deliver($this->signed('500'));

        self::assertSame([[self::TX, 500.0, self::ID, 'JPY']], $this->processor->credits);
    }

    public function test_repeated_paid_notification_is_acknowledged_and_not_throttled(): void
    {
        $this->processor->throw = new InvoiceAlreadyPaidException('Invoice is already paid');

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('YES', $response->getContent());
        self::assertSame([], $this->intake->throttled, 'a provider retry is expected traffic');
    }

    public function test_wrong_signature_applies_nothing_and_is_refused_without_a_reason(): void
    {
        $response = $this->deliver($this->request('POST', [
            'tx' => self::TX,
            'amount' => '42.00',
            'sign' => md5('forged'),
        ]));

        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->processor->reversals);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('rejected', $response->getContent());
        self::assertSame([self::ID . '@198.51.100.7'], $this->intake->throttled);
    }

    public function test_amount_changed_after_signing_is_refused(): void
    {
        $request = $this->request('POST', [
            'tx' => self::TX,
            'amount' => '4200.00',
            'sign' => FakeNativeGateway::sign(self::TX, '42.00', self::SECRET),
        ]);

        self::assertSame(400, $this->deliver($request)->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    public function test_flood_of_invalid_notifications_gets_429(): void
    {
        $this->intake->limitExceeded = true;

        $response = $this->deliver($this->request('POST', ['tx' => self::TX, 'amount' => '1', 'sign' => 'bad']));

        self::assertSame(429, $response->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    /** @return iterable<string, array{0: string}> */
    public static function creditRefusals(): iterable
    {
        yield 'amount below the invoice' => ['Amount too low: expected at least 41.58, received 1'];
        yield 'currency mismatch' => ['Payment currency does not match the invoice'];
        yield 'invoice of another gateway' => ['Invoice does not belong to this gateway'];
        yield 'unknown invoice' => ["Invoice wasn't found"];
    }

    #[DataProvider('creditRefusals')]
    public function test_refusal_of_the_credit_path_is_a_rejection_that_hides_its_reason(string $reason): void
    {
        $this->processor->throw = new PaymentException($reason);

        $response = $this->deliver($this->signed('1.00'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('rejected', $response->getContent());
        self::assertCount(1, $this->intake->throttled);
    }

    public function test_unexpected_core_failure_asks_the_gateway_to_retry(): void
    {
        $this->processor->throw = new RuntimeException('connection lost');

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame([], $this->intake->throttled);
    }

    public function test_retry_later_from_the_driver_is_answered_with_503(): void
    {
        $this->driver->parser = static fn(): never => throw new RetryLater('payment not visible yet');

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->intake->throttled);
    }

    public function test_authentic_but_irrelevant_notification_is_accepted_without_effect(): void
    {
        $this->driver->parser = static fn(): ?GatewayEvent => null;

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('YES', $response->getContent());
        self::assertSame([], $this->processor->credits);
    }

    public function test_driver_crash_while_parsing_applies_nothing(): void
    {
        $this->driver->parser = static fn(): never => throw new RuntimeException('undefined index');

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    public function test_get_notification_is_refused_unless_the_driver_declares_it(): void
    {
        $request = $this->signed('42.00', 'GET');

        $response = $this->deliver($request);

        self::assertSame(405, $response->getStatusCode());
        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->intake->throttled);

        $this->driver->definition = GatewayDefinition::make(self::ID)->ack('OK')->acceptsGet();

        $response = $this->deliver($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('OK', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame([[self::TX, 42.0, self::ID, null]], $this->processor->credits);
    }

    public function test_get_notification_with_a_wrong_signature_is_refused_like_post(): void
    {
        $this->driver->definition = GatewayDefinition::make(self::ID)->acceptsGet();

        $response = $this->deliver($this->request('GET', ['tx' => self::TX, 'amount' => '42.00', 'sign' => 'bad']));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    public function test_other_http_verbs_are_refused(): void
    {
        $this->driver->definition = GatewayDefinition::make(self::ID)->acceptsGet();

        self::assertSame(405, $this->deliver($this->signed('42.00', 'PUT'))->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    public function test_unknown_or_disabled_gateway_is_404(): void
    {
        self::assertSame(
            404,
            $this->intake->handle('Unknown', $this->signed('42.00'), NotificationKind::Webhook)->getStatusCode(),
        );

        $this->intake->gateway = null;

        self::assertSame(404, $this->deliver($this->signed('42.00'))->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    public function test_driver_can_answer_in_its_own_format(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new class() extends FakeNativeGateway {
            public function acknowledge(Notification $notification, WebhookOutcome $outcome): Response
            {
                return new JsonResponse(
                    ['result' => $outcome->status === OutcomeStatus::Rejected ? 'error' : 'ok'],
                    $outcome->status === OutcomeStatus::Rejected ? 422 : 201,
                );
            }
        });
        $intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );
        $intake->gateway = $this->intake->gateway;

        $accepted = $intake->handle(self::ID, $this->signed('42.00'), NotificationKind::Webhook);
        $rejected = $intake->handle(
            self::ID,
            $this->request('POST', ['tx' => self::TX, 'amount' => '1', 'sign' => 'bad']),
            NotificationKind::Webhook,
        );

        self::assertSame([201, '{"result":"ok"}'], [$accepted->getStatusCode(), $accepted->getContent()]);
        self::assertSame([422, '{"result":"error"}'], [$rejected->getStatusCode(), $rejected->getContent()]);
    }

    public function test_acknowledge_is_handed_the_gateway_settings(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new class() extends FakeNativeGateway {
            public function acknowledge(Notification $notification, WebhookOutcome $outcome): Response
            {
                return new Response(hash_hmac('md5', 'ok', (string) $outcome->context?->settings->string('secret')));
            }
        });
        $intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );
        $intake->gateway = $this->intake->gateway;

        $response = $intake->handle(self::ID, $this->signed('42.00'), NotificationKind::Webhook);

        self::assertSame(hash_hmac('md5', 'ok', self::SECRET), $response->getContent());
    }

    public function test_a_gateway_that_asks_is_answered_by_the_driver_and_a_refusal_spends_the_limit(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new class() extends FakeNativeGateway implements
            AnswersGatewayCalls {
            public function answer(Notification $notification, GatewayContext $ctx, GatewayDesk $desk): Response
            {
                if ($notification->input('token') !== $ctx->settings->string('secret')) {
                    $desk->refuse();

                    return new JsonResponse(['error' => -32504]);
                }

                return new JsonResponse(['allow' => $desk->invoice((string) $notification->input('tx')) !== null]);
            }
        });
        $intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );
        $intake->gateway = $this->intake->gateway;
        $ask = fn(string $token): Response => $intake->handle(
            self::ID,
            $this->request('POST', ['token' => $token, 'tx' => 'unknown']),
            NotificationKind::Webhook,
        );

        $allowed = $ask(self::SECRET);
        $refused = $ask('wrong');

        self::assertSame('{"allow":false}', $allowed->getContent());
        self::assertSame([200, '{"error":-32504}'], [$refused->getStatusCode(), $refused->getContent()]);
        self::assertSame(['ignored', 'rejected'], array_column($intake->memory->notes, 'state'));
        self::assertCount(1, $intake->throttled, 'only the refused call spends the limit');

        $intake->limitExceeded = true;
        self::assertSame(429, $ask('wrong')->getStatusCode());
        self::assertSame([], $this->processor->credits);
    }

    public function test_broken_acknowledge_falls_back_to_the_default_answer(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new class() extends FakeNativeGateway {
            public function acknowledge(Notification $notification, WebhookOutcome $outcome): Response
            {
                throw new RuntimeException('boom');
            }
        });
        $intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );
        $intake->gateway = $this->intake->gateway;

        $response = $intake->handle(self::ID, $this->signed('42.00'), NotificationKind::Webhook);

        self::assertSame([200, 'YES'], [$response->getStatusCode(), $response->getContent()]);
        self::assertCount(1, $this->processor->credits);
    }

    public function test_event_naming_only_the_gateway_payment_is_applied_to_the_invoice_of_this_gateway(): void
    {
        $this->intake->byExternalId[self::ID . '|pi_123'] = $this->invoice();
        $this->intake->byExternalId['Other|pi_999'] = $this->invoice('Other');

        $found = $this->intake->apply(
            GatewayEvent::paid(null, Money::ofMinor(4200, 'USD'), 'evt_1', 'pi_123'),
            self::ID,
            'webhook',
        );
        $foreign = $this->intake->apply(
            GatewayEvent::paid(null, Money::ofMinor(4200, 'USD'), 'evt_2', 'pi_999'),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Accepted, $found->status);
        self::assertSame(OutcomeStatus::Rejected, $foreign->status);
        self::assertSame('invoice_not_found', $foreign->reason);
        self::assertSame([[self::TX, 42.0, self::ID, 'USD']], $this->processor->credits);
    }

    public function test_invoice_learns_the_gateway_payment_id_from_a_verified_event(): void
    {
        $this->intake->invoice = $this->invoice();

        $this->intake->apply(
            GatewayEvent::paid(self::TX, Money::ofMajor('42.00', 'USD'), 'evt_1', 'pi_123'),
            self::ID,
            'webhook',
        );

        self::assertSame([['externalId', 7, 'pi_123']], $this->intake->recorded->calls);
    }

    public function test_payment_of_another_gateway_payment_than_the_invoice_was_started_with_is_refused(): void
    {
        $this->intake->invoice = $this->invoice();
        $this->intake->invoice->externalId = 'ord_ours';

        $outcome = $this->intake->apply(
            GatewayEvent::paid(self::TX, Money::ofMajor('42.00', 'USD'), 'evt_1', 'ord_foreign'),
            self::ID,
            'webhook',
        );

        self::assertSame([OutcomeStatus::Rejected, 'external_id_mismatch'], [$outcome->status, $outcome->reason]);
        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->intake->recorded->calls);
    }

    public function test_event_naming_its_start_replaces_the_id_only_for_an_invoice_started_so(): void
    {
        $this->intake->invoice = $this->invoice();
        $this->intake->invoice->externalId = 'link_ours';
        $paid = static fn(string $start): GatewayEvent => GatewayEvent::paid(
            self::TX,
            Money::ofMajor('42.00', 'USD'),
            'evt_' . $start,
            'pay_1',
        )->startedAs($start);

        $foreign = $this->intake->apply($paid('link_foreign'), self::ID, 'webhook');
        $ours = $this->intake->apply($paid('link_ours'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Rejected, $foreign->status);
        self::assertSame(OutcomeStatus::Accepted, $ours->status);
        self::assertSame([['externalId', 7, 'pay_1']], $this->intake->recorded->calls);
        self::assertCount(1, $this->processor->credits);

        $this->intake->invoice->externalId = null;
        self::assertSame(OutcomeStatus::Rejected, $this->intake->apply($paid('link_x'), self::ID, 'webhook')->status);
    }

    public function test_event_bound_to_its_start_without_naming_it_is_refused(): void
    {
        $this->intake->invoice = $this->invoice();

        $outcome = $this->intake->apply(
            GatewayEvent::paid(self::TX, Money::ofMajor('42.00', 'USD'), 'evt_1', 'pay_foreign')->startedAs(''),
            self::ID,
            'webhook',
        );

        self::assertSame([OutcomeStatus::Rejected, 'external_id_mismatch'], [$outcome->status, $outcome->reason]);
        self::assertSame([], $this->processor->credits);
    }

    public function test_payment_of_an_earlier_start_of_the_invoice_is_credited(): void
    {
        $this->intake->invoice = $this->invoice();
        $this->intake->invoice->externalId = 'ord_second';
        $this->intake->invoice->setAdditional([InvoiceStates::STARTED => ['ord_first']]);

        $first = $this->intake->apply(
            GatewayEvent::paid(self::TX, Money::ofMajor('42.00', 'USD'), 'evt_1', 'ord_first'),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Accepted, $first->status);
        self::assertSame([['externalId', 7, 'ord_first']], $this->intake->recorded->calls);
    }

    public function test_bare_amount_from_a_gateway_of_several_currencies_is_refused(): void
    {
        $this->driver->definition = GatewayDefinition::make('FakeNative')->fields(Field::secret('secret'))->ack('YES');
        $this->intake->invoice = $this->invoice();

        $outcome = $this->intake->apply(GatewayEvent::paid(self::TX, '42.00', 'evt_1'), self::ID, 'webhook');

        self::assertSame([OutcomeStatus::Rejected, 'currency_unstated'], [$outcome->status, $outcome->reason]);
        self::assertSame([], $this->processor->credits);
    }

    public function test_invoice_of_another_gateway_does_not_learn_a_payment_id(): void
    {
        $this->intake->invoice = $this->invoice('Other');

        $this->intake->apply(GatewayEvent::pending(self::TX, 'evt_1', 'pi_123'), self::ID, 'webhook');

        self::assertSame([], $this->intake->recorded->calls);
    }

    public function test_repeat_of_an_applied_event_is_answered_the_same_and_applied_once(): void
    {
        $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(self::TX, '42.00', 'evt_1');

        $first = $this->deliver($this->signed('42.00'));
        $second = $this->deliver($this->signed('42.00'));

        self::assertSame([200, 'YES'], [$first->getStatusCode(), $first->getContent()]);
        self::assertSame([200, 'YES'], [$second->getStatusCode(), $second->getContent()]);
        self::assertCount(1, $this->processor->credits, 'the second delivery never reaches the credit path');
        self::assertSame(2, $this->intake->memory->rows[0]['attempts']);
        self::assertSame([], $this->intake->throttled);
    }

    public function test_repeated_failed_notification_is_announced_once(): void
    {
        $this->intake->invoice = $this->invoice();
        $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::failed(self::TX, 'declined');

        $dispatched = 0;
        $this->events->addListener(PaymentFailedEvent::NAME, static function () use (&$dispatched): void {
            $dispatched++;
        });

        $this->deliver($this->signed('42.00'));
        $repeat = $this->deliver($this->signed('42.00'));

        self::assertSame(200, $repeat->getStatusCode());
        self::assertSame(1, $dispatched);
        self::assertCount(1, $this->intake->audited);
        self::assertSame([['failed', 7, null]], $this->intake->recorded->calls);
    }

    public function test_event_that_failed_on_our_side_is_applied_again_on_the_next_delivery(): void
    {
        $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::paid(self::TX, '42.00', 'evt_1');
        $this->processor->throw = new RuntimeException('deadlock');

        $failed = $this->deliver($this->signed('42.00'));
        self::assertSame(503, $failed->getStatusCode());
        self::assertSame('failed', $this->intake->memory->rows[0]['state']);

        $this->processor->throw = null;
        $retried = $this->deliver($this->signed('42.00'));

        self::assertSame([200, 'YES'], [$retried->getStatusCode(), $retried->getContent()]);
        self::assertCount(2, $this->processor->credits);
        self::assertSame('processed', $this->intake->memory->rows[0]['state']);
    }

    public function test_temporary_failure_of_the_credit_path_asks_for_a_retry_and_spends_no_limit(): void
    {
        $this->processor->throw = new RetryLater('Payment processing failed: connection lost');

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame([], $this->intake->throttled, 'our own failure is not an invalid notification');
        self::assertSame('failed', $this->intake->memory->rows[0]['state']);
    }

    public function test_unavailable_journal_applies_nothing_and_asks_for_a_retry(): void
    {
        $this->intake->memory->down = true;

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(503, $response->getStatusCode());
        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->intake->throttled);
    }

    public function test_failure_before_the_notification_is_read_asks_for_a_retry(): void
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, $this->driver);
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new FakeNativeGateway());
        $intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );

        $response = $intake->handle(self::ID, $this->signed('42.00'), NotificationKind::Webhook);

        self::assertSame(503, $response->getStatusCode(), 'two drivers claim the id: neither may handle money');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame([], $intake->throttled);
    }

    public function test_refused_notification_is_journaled_masked_and_only_within_the_limit(): void
    {
        $forged = $this->request('POST', ['tx' => self::TX, 'amount' => '42.00', 'sign' => md5('forged')]);

        $this->deliver($forged);

        self::assertCount(1, $this->intake->memory->notes);
        $note = $this->intake->memory->notes[0];
        self::assertSame([self::ID, 'webhook', 'rejected', 'invalid_notification'], [
            $note['gateway'],
            $note['origin'],
            $note['state'],
            $note['reason'],
        ]);
        self::assertSame('POST', $note['http']['http_method']);
        self::assertSame('198.51.100.7', $note['http']['ip']);
        self::assertStringContainsString(self::TX, $note['http']['body']);
        self::assertStringNotContainsString(md5('forged'), $note['http']['body']);
        self::assertSame([], $this->intake->memory->rows, 'an unverified request claims no event key');

        $this->intake->limitExceeded = true;
        $this->deliver($forged);

        self::assertCount(1, $this->intake->memory->notes, 'a flood must not fill the journal');
    }

    public function test_authentic_but_irrelevant_notification_is_journaled_as_ignored(): void
    {
        $this->driver->parser = static fn(): ?GatewayEvent => null;

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ignored', $this->intake->memory->notes[0]['state']);
        self::assertSame([], $this->intake->memory->rows);
    }

    public function test_one_event_id_on_two_invoices_or_two_event_types_is_two_events(): void
    {
        $total = static fn(string $tx): string => EventJournal::key(GatewayEvent::refundedTotal($tx, Money::ofMinor(
            5000,
            'USD',
        )));

        self::assertNotSame($total('tx_1'), $total('tx_2'), 'a cumulative refund id repeats across invoices');
        self::assertSame($total('tx_1'), $total('tx_1'));
        self::assertNotSame(
            EventJournal::key(GatewayEvent::pending(self::TX, 'pay_1')),
            EventJournal::key(GatewayEvent::paid(self::TX, '42.00', 'pay_1')),
            'a driver reusing the payment id as the event id must not lose the payment',
        );
        self::assertNotSame(
            EventJournal::key(GatewayEvent::paid(self::TX, '42.00')),
            EventJournal::key(GatewayEvent::paid(self::TX, '43.00')),
        );
    }

    public function test_failed_event_is_announced_once_and_is_not_an_invalid_attempt(): void
    {
        $invoice = $this->invoice();
        $this->intake->invoice = $invoice;
        $this->driver->parser = static fn(): GatewayEvent => GatewayEvent::failed(self::TX, 'declined');

        $seen = [];
        $this->events->addListener(PaymentFailedEvent::NAME, static function (PaymentFailedEvent $e) use (
            &$seen,
        ): void {
            $seen[] = [$e->getInvoice(), $e->getReason(), $e->getResponse()];
        });

        $response = $this->deliver($this->signed('42.00'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([[$invoice, 'declined', null]], $seen);
        self::assertSame('payment.invoice.failed', $this->intake->audited[0][0]);
        self::assertSame(self::TX, $this->intake->audited[0][1]);
        self::assertSame([], $this->intake->throttled);
        self::assertSame([], $this->processor->credits);
    }

    /** @return iterable<string, array{0: ?string, 1: bool}> */
    public static function unmatchedFailures(): iterable
    {
        yield 'unknown invoice' => [null, false];
        yield 'invoice of another gateway' => ['Other', false];
        yield 'invoice already paid' => [self::ID, true];
    }

    #[DataProvider('unmatchedFailures')]
    public function test_failed_event_for_an_unmatched_invoice_announces_nothing(?string $gateway, bool $paid): void
    {
        $this->intake->invoice = $gateway === null ? null : $this->invoice($gateway, $paid);

        $dispatched = 0;
        $this->events->addListener(PaymentFailedEvent::NAME, static function () use (&$dispatched): void {
            $dispatched++;
        });

        $outcome = $this->intake->apply(GatewayEvent::failed(self::TX, 'declined'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Ignored, $outcome->status);
        self::assertSame(0, $dispatched);
        self::assertSame([], $this->intake->audited);
    }

    public function test_throwing_failure_listener_does_not_break_the_answer(): void
    {
        $this->intake->invoice = $this->invoice();
        $this->events->addListener(PaymentFailedEvent::NAME, static fn(): never => throw new RuntimeException('x'));

        $outcome = $this->intake->apply(GatewayEvent::failed(self::TX), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Ignored, $outcome->status);
    }

    public function test_pending_event_marks_the_invoice_and_moves_no_money(): void
    {
        $this->intake->invoice = $this->invoice();

        $outcome = $this->intake->apply(GatewayEvent::pending(self::TX), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Ignored, $outcome->status);
        self::assertSame([['pending', 7, null]], $this->intake->recorded->calls);
        self::assertSame([], $this->processor->credits);
        self::assertSame([], $this->processor->reversals);
    }

    public function test_partial_refund_becomes_a_reversal_in_ledger_units(): void
    {
        $outcome = $this->intake->apply(
            GatewayEvent::refund(self::TX, Money::ofMajor('30.00', 'USD'), 're_1', null, 'requested'),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        [$reversal, $expectedGateway] = $this->processor->reversals[0];
        self::assertSame(PaymentReversalType::Refund, $reversal->type);
        self::assertSame(self::TX, $reversal->transactionId);
        self::assertSame('re_1', $reversal->gatewayEventId);
        self::assertSame(3000, $reversal->amountMinor);
        self::assertSame('USD', $reversal->currency);
        self::assertSame('requested', $reversal->reason);
        self::assertSame(self::ID, $expectedGateway);
        self::assertSame([], $this->processor->credits);
    }

    public function test_refund_in_a_zero_decimal_currency_keeps_its_own_scale(): void
    {
        $this->intake->apply(GatewayEvent::refund(self::TX, Money::ofMinor(500, 'JPY'), 're_1'), self::ID, 'poll');

        $reversal = $this->processor->reversals[0][0];
        self::assertSame([500, 0], [$reversal->amountMinor, $reversal->places]);
    }

    public function test_full_refund_passes_no_amount(): void
    {
        $this->intake->apply(GatewayEvent::refund(self::TX, null, 're_full'), self::ID, 'webhook');

        self::assertNull($this->processor->reversals[0][0]->amountMinor);
        self::assertNull($this->processor->reversals[0][0]->currency);
    }

    public function test_refund_already_applied_is_a_duplicate(): void
    {
        $this->processor->reversalApplied = false;

        $outcome = $this->intake->apply(GatewayEvent::refund(self::TX, null, 're_1'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Duplicate, $outcome->status);
    }

    public function test_refund_refused_by_the_ledger_is_rejected(): void
    {
        $this->processor->throw = new PaymentException('Refund exceeds the amount left on the invoice');

        $outcome = $this->intake->apply(GatewayEvent::refund(self::TX, null, 're_1'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Rejected, $outcome->status);
    }

    public function test_cumulative_refund_reaches_the_ledger_as_a_running_total(): void
    {
        $outcome = $this->intake->apply(
            GatewayEvent::refundedTotal(self::TX, Money::ofMinor(3000, 'USD')),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        self::assertTrue($this->processor->reversals[0][0]->cumulative, 'the ledger computes the delta under its lock');
        self::assertSame(3000, $this->processor->reversals[0][0]->amountMinor);
        self::assertSame('total:3000', $this->processor->reversals[0][0]->gatewayEventId);
    }

    public function test_cumulative_refund_the_ledger_already_holds_is_a_duplicate(): void
    {
        $this->processor->reversalApplied = false;

        $outcome = $this->intake->apply(
            GatewayEvent::refundedTotal(self::TX, Money::ofMinor(3000, 'USD')),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Duplicate, $outcome->status);
    }

    public function test_cumulative_total_of_zero_touches_nothing(): void
    {
        $outcome = $this->intake->apply(
            GatewayEvent::refundedTotal(self::TX, Money::ofMinor(0, 'USD')),
            self::ID,
            'webhook',
        );

        self::assertSame(OutcomeStatus::Duplicate, $outcome->status);
        self::assertSame([], $this->processor->reversals);
    }

    /** @return iterable<string, array{0: GatewayEvent, 1: PaymentReversalType}> */
    public static function disputes(): iterable
    {
        yield 'opened' => [GatewayEvent::disputeOpened(self::TX, 'dp_1:opened'), PaymentReversalType::DisputeOpened];
        yield 'won' => [GatewayEvent::disputeWon(self::TX, 'dp_1:won'), PaymentReversalType::DisputeWon];
        yield 'lost' => [GatewayEvent::disputeLost(self::TX, 'dp_1:lost'), PaymentReversalType::DisputeLost];
    }

    #[DataProvider('disputes')]
    public function test_dispute_events_become_reversals_of_the_same_type(
        GatewayEvent $event,
        PaymentReversalType $type,
    ): void {
        $outcome = $this->intake->apply($event, self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        self::assertSame($type, $this->processor->reversals[0][0]->type);
        self::assertSame($event->eventId, $this->processor->reversals[0][0]->gatewayEventId);
        self::assertNull($this->processor->reversals[0][0]->amountMinor);
        self::assertSame(self::ID, $this->processor->reversals[0][1]);
    }

    public function test_payer_return_is_parsed_only_for_a_driver_that_handles_it(): void
    {
        $request = $this->signed('42.00', 'GET');

        self::assertSame(404, $this->intake->handle(self::ID, $request, NotificationKind::Return)->getStatusCode());
        self::assertSame([], $this->processor->credits);

        $this->driver->definition = GatewayDefinition::make(self::ID)->handlesReturn();
        $kinds = [];
        $this->driver->parser = static function (Notification $n) use (&$kinds): GatewayEvent {
            $kinds[] = $n->kind;

            return GatewayEvent::paid((string) $n->input('tx'), (string) $n->input('amount'));
        };

        self::assertSame(200, $this->intake->handle(self::ID, $request, NotificationKind::Return)->getStatusCode());
        self::assertSame([NotificationKind::Return], $kinds);
        self::assertSame([[self::TX, 42.0, self::ID, null]], $this->processor->credits);
    }

    public function test_a_gateway_that_asks_and_fails_verification_is_refused_with_400_and_spends_the_limit(): void
    {
        $intake = $this->asking(static function (): Response {
            throw new InvalidNotification('bad token');
        });

        $response = $intake->handle(self::ID, $this->request('POST', ['tx' => self::TX]), NotificationKind::Webhook);

        self::assertSame([400, 'rejected'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame('text/plain', $response->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertSame(['rejected'], array_column($intake->memory->notes, 'state'));
        self::assertCount(1, $intake->throttled);
    }

    public function test_a_gateway_that_asks_while_we_are_down_is_asked_to_retry_without_a_trace(): void
    {
        $intake = $this->asking(static function (): Response {
            throw new RetryLater('database down');
        });

        $response = $intake->handle(self::ID, $this->request('POST', ['tx' => self::TX]), NotificationKind::Webhook);

        self::assertSame([503, 'retry'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame([], $intake->memory->notes);
        self::assertSame([], $intake->throttled);
    }

    public function test_the_answer_of_a_gateway_that_asks_is_never_cached(): void
    {
        $intake = $this->asking(static fn(): Response => new JsonResponse(['ok' => true]));

        $response = $intake->handle(self::ID, $this->request('POST', ['tx' => self::TX]), NotificationKind::Webhook);

        self::assertSame('{"ok":true}', $response->getContent());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_gateway_that_asks_does_not_see_the_invoice_of_another_gateway(): void
    {
        $intake = $this->asking(static fn(
            Notification $n,
            GatewayContext $ctx,
            GatewayDesk $desk,
        ): Response => new JsonResponse([
            'allow' => $desk->invoice((string) $n->input('tx')) !== null,
        ]));
        $intake->invoice = $this->invoice('OtherGateway');

        $response = $intake->handle(self::ID, $this->request('POST', ['tx' => self::TX]), NotificationKind::Webhook);

        self::assertSame([200, '{"allow":false}'], [$response->getStatusCode(), $response->getContent()]);
    }

    public function test_a_request_without_a_client_address_is_still_verified_and_applied(): void
    {
        $request = $this->signed('42.00');
        $request->server->remove('REMOTE_ADDR');

        self::assertSame(200, $this->deliver($request)->getStatusCode());
        self::assertSame([[self::TX, 42.0, self::ID, null]], $this->processor->credits);
    }

    public function test_bare_amount_in_the_currency_the_payment_was_started_in_is_credited(): void
    {
        $this->intake->invoice = $this->invoice();

        $outcome = $this->intake->apply(GatewayEvent::paid(self::TX, '42,50', 'evt_1'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
        self::assertSame([[self::TX, 42.5, self::ID, null]], $this->processor->credits);
    }

    public function test_bare_amount_from_a_single_currency_gateway_matches_the_code_however_it_is_written(): void
    {
        $this->driver->definition = GatewayDefinition::make('FakeNative')
            ->fields(Field::secret('secret'))
            ->currencies('USD');
        $this->intake->invoice = $this->invoice();
        $this->intake->invoice->currency->code = ' usd ';

        $outcome = $this->intake->apply(GatewayEvent::paid(self::TX, '42.00', 'evt_1'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
    }

    public function test_a_gateway_whose_payment_id_changes_is_not_held_to_the_started_one(): void
    {
        $this->driver->definition = GatewayDefinition::make('FakeNative')
            ->fields(Field::secret('secret'))
            ->chargesStartCurrency()
            ->paymentIdChanges();
        $this->intake->invoice = $this->invoice();
        $this->intake->invoice->externalId = 'pay_1';

        $outcome = $this->intake->apply(GatewayEvent::paid(self::TX, '42.00', 'evt_1', 'pay_2'), self::ID, 'webhook');

        self::assertSame(OutcomeStatus::Accepted, $outcome->status);
    }

    public function test_a_gateway_without_a_driver_is_held_to_the_started_payment_id(): void
    {
        $this->intake->invoice = $this->invoice('Gone');
        $this->intake->invoice->externalId = 'pay_1';

        $outcome = $this->intake->apply(GatewayEvent::pending(self::TX, 'evt_1', 'pay_2'), 'Gone', 'poll');

        self::assertSame([OutcomeStatus::Rejected, 'external_id_mismatch'], [$outcome->status, $outcome->reason]);
    }

    public function test_a_long_payment_id_is_compared_as_it_was_stored(): void
    {
        $this->intake->invoice = $this->invoice();

        foreach ([
            [str_repeat('a', 200), str_repeat('a', 128)],
            [str_repeat('a', 127) . 'жж', str_repeat('a', 127)],
        ] as [$sent, $stored]) {
            $this->intake->invoice->externalId = $stored;

            $outcome = $this->intake->apply(
                GatewayEvent::paid(self::TX, '42.00', 'evt_' . strlen($sent), $sent),
                self::ID,
                'webhook',
            );

            self::assertSame(OutcomeStatus::Accepted, $outcome->status, $stored);
        }
    }

    public function test_pending_event_without_an_invoice_touches_nothing(): void
    {
        $outcome = $this->intake->apply(GatewayEvent::pending(self::TX, 'evt_1'), self::ID, 'webhook');

        self::assertSame([OutcomeStatus::Ignored, 'pending'], [$outcome->status, $outcome->reason]);
        self::assertSame([], $this->intake->recorded->calls);
    }

    public function test_failed_payment_is_audited_as_unsuccessful_with_its_gateway_and_reason(): void
    {
        $this->intake->invoice = $this->invoice();

        $this->intake->apply(GatewayEvent::failed(self::TX, 'declined', 'evt_1'), self::ID, 'webhook');

        self::assertSame(
            [[
                'payment.invoice.failed',
                self::TX,
                ['gateway' => self::ID, 'message' => 'declined', 'successful' => false],
            ]],
            $this->intake->audited,
        );
    }

    public function test_refund_of_nothing_is_malformed(): void
    {
        $outcome = $this->intake->apply(
            GatewayEvent::refund(self::TX, Money::ofMinor(0, 'USD'), 're_0'),
            self::ID,
            'webhook',
        );

        self::assertSame([OutcomeStatus::Rejected, 'malformed_reversal'], [$outcome->status, $outcome->reason]);
        self::assertSame([], $this->processor->reversals);
    }

    /** @param callable(Notification, GatewayContext, GatewayDesk): Response $answer */
    private function asking(callable $answer): TestableIntake
    {
        $surfaces = new SurfaceRegistry();
        $surfaces->add(SurfaceKeys::PAYMENT_GATEWAY, new class($answer) extends FakeNativeGateway implements
            AnswersGatewayCalls {
            /** @var callable(Notification, GatewayContext, GatewayDesk): Response */
            private $answer;

            public function __construct(callable $answer)
            {
                $this->answer = $answer;
            }

            public function answer(Notification $notification, GatewayContext $ctx, GatewayDesk $desk): Response
            {
                return ( $this->answer )($notification, $ctx, $desk);
            }
        });
        $intake = new TestableIntake(
            new GatewayRegistry($surfaces, new PaymentDriverFactory()),
            $this->processor,
            $this->events,
        );
        $intake->gateway = $this->intake->gateway;

        return $intake;
    }

    private function deliver(Request $request): Response
    {
        return $this->intake->handle(self::ID, $request, NotificationKind::Webhook);
    }

    private function signed(string $amount, string $method = 'POST'): Request
    {
        return $this->request($method, [
            'tx' => self::TX,
            'amount' => $amount,
            'sign' => FakeNativeGateway::sign(self::TX, $amount, self::SECRET),
        ]);
    }

    /** @param array<string, string> $params */
    private function request(string $method, array $params): Request
    {
        return Request::create('/api/payments/' . self::ID . '/webhook', $method, $params, server: [
            'REMOTE_ADDR' => '198.51.100.7',
        ]);
    }

    private function invoice(string $gateway = self::ID, bool $paid = false): PaymentInvoice
    {
        $invoice = new PaymentInvoice();
        $invoice->id = 7;
        $invoice->transactionId = self::TX;
        $invoice->gateway = $gateway;
        $invoice->isPaid = $paid;
        $invoice->currency = new Currency();
        $invoice->currency->code = 'USD';

        return $invoice;
    }
}
