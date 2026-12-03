<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Payment\Support\DriverFields;
use Flute\Core\App;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\Bots\InboxCommand;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\Values\InboxQuery;
use Flute\Core\Modules\Payments\Controllers\PaymentsViewController;
use Flute\Core\Modules\Payments\Controllers\TransferProofController;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Gateway\Money;
use Flute\Core\Modules\Payments\Review\ReviewQueue;
use Flute\Core\Modules\Payments\Review\TransferGateway;
use Flute\Core\Modules\Payments\Review\TransferReviews;
use Flute\Core\Players\Actor;
use Flute\Core\Storage\PrivateFiles;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Top-up by a transfer to the site's own details: the payer's proof, the staff queue, one credit whoever decides first, and the bot buttons.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TransferReviewIntegrationTest extends IntegrationTestCase
{
    /** @var list<object> */
    private array $created = [];

    private string $tag = '';

    public function test_details_list_the_methods_for_the_amount_and_the_sum_with_its_tail(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->invoice();
            user()->setCurrentUser($player);

            $view = ( new PaymentsViewController() )->processPayment($invoice->transactionId);
            $html = $view instanceof \Symfony\Component\HttpFoundation\Response
                ? (string) $view->getContent()
                : $view->render();

            $minor = (int) json_decode((string) $this->row($invoice)['additional'], true)['due_minor'];
            self::assertGreaterThan(4200, $minor, 'a tail is added');
            self::assertLessThan(4300, $minor);
            $due = Money::ofMinor($minor, 'RUB');
            self::assertStringContainsString($due->decimal() . ' RUB', $html);

            ( new PaymentsViewController() )->processPayment($invoice->transactionId);
            self::assertSame(
                $minor,
                (int) json_decode((string) $this->row($invoice)['additional'], true)['due_minor'],
                'the same invoice keeps its sum',
            );
            self::assertStringContainsString('2200 0000 0000 0001', $html);
            self::assertStringNotContainsString(
                '4100 big only',
                $html,
                'a method whose minimum is above the amount is hidden',
            );
            self::assertStringContainsString('data-copy-value', $html);
            self::assertStringContainsString('/proof', $html);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_open_requests_of_one_amount_never_share_a_sum_and_a_full_set_is_refused(): void
    {
        $this->boot();
        try {
            $player = $this->user('player');
            $tails = app(\Flute\Core\Modules\Payments\Review\TransferTails::class);
            $base = Money::ofMajor('42.00', 'RUB');
            $seen = [];
            for ($i = 0; $i < 99; $i++) {
                [, $invoice] = $this->invoice($player);
                $seen[] = $tails->reserve($invoice, $base)->minor;
            }
            self::assertCount(99, array_unique($seen), 'every open request transfers its own sum');

            [, $last] = $this->invoice($player);
            try {
                $tails->reserve($last, $base);
                self::fail('the hundredth request of the same amount is refused');
            } catch (PaymentException $e) {
                self::assertStringContainsString('1', $e->getMessage());
            }
        } finally {
            $this->cleanUp();
        }
    }

    public function test_a_decided_proof_is_kept_for_its_days_then_deleted_and_goes_with_the_user_data(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            $path = TransferReviews::proof($this->fresh($invoice))['path'];
            app(TransferReviews::class)->confirm($this->fresh($invoice), $this->staff());

            $reviews = app(TransferReviews::class);
            self::assertSame(0, $reviews->purgeExpiredProofs(), 'kept within its days');
            self::assertTrue(app(PrivateFiles::class)->disk()->exists($path));
            self::assertGreaterThanOrEqual(1, $reviews->purgeExpiredProofs(new \DateTimeImmutable('+91 days')));
            self::assertFalse(app(PrivateFiles::class)->disk()->exists($path));
            self::assertStringNotContainsString('"proof"', (string) $this->row($invoice)['additional']);

            [, $other] = $this->submitted($player);
            $data = app(\Flute\Core\Modules\Payments\Review\TransferData::class);
            self::assertCount(2, $data->export($player));
            $otherPath = TransferReviews::proof($this->fresh($other))['path'];
            $data->erase($player);
            self::assertTrue(
                app(PrivateFiles::class)->disk()->exists($otherPath),
                'nothing leaves the disk inside the transaction',
            );
            $data->afterErase($player);
            self::assertFalse(app(PrivateFiles::class)->disk()->exists($otherPath), 'after the commit the receipts go');

            [, $third] = $this->submitted();
            $thirdPath = TransferReviews::proof($this->fresh($third))['path'];
            TransferReviews::forget($this->fresh($third));
            self::assertFalse(
                app(PrivateFiles::class)->disk()->exists($thirdPath),
                'an invoice deleted takes its receipt along',
            );
        } finally {
            $this->cleanUp();
        }
    }

    public function test_an_erasure_that_rolls_back_keeps_the_receipts_and_one_that_commits_drops_them(): void
    {
        $app = $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            $path = TransferReviews::proof($this->fresh($invoice))['path'];
            $job = $app->get(\Flute\Core\Privacy\Jobs\EraseUserDataJob::class);

            $failing = new class implements \Flute\Core\Privacy\Contracts\PersonalDataContributor {
                public bool $armed = true;

                public function key(): string
                {
                    return 'phpunit_failing';
                }

                public function export(User $user): array
                {
                    return [];
                }

                public function erase(User $user): void
                {
                    if ($this->armed) {
                        throw new \RuntimeException('phpunit: erasure fails late');
                    }
                }
            };
            $app->get(\Flute\Core\Surfaces\SurfaceRegistry::class)->add(
                \Flute\Core\Surfaces\SurfaceKeys::PRIVACY_CONTRIBUTOR,
                $failing,
            );

            $caught = null;
            try {
                $job->handle(['user_id' => $player->id, 'confirmed' => true]);
            } catch (\RuntimeException $e) {
                $caught = $e;
            }
            self::assertSame('phpunit: erasure fails late', $caught?->getMessage(), 'the erasure was meant to fail');
            self::assertTrue(
                app(PrivateFiles::class)->disk()->exists($path),
                'a rolled-back erasure keeps the receipt',
            );

            $failing->armed = false;
            $job->handle(['user_id' => $player->id, 'confirmed' => true]);
            self::assertFalse(app(PrivateFiles::class)->disk()->exists($path), 'a committed erasure drops it');
        } finally {
            $this->cleanUp();
        }
    }

    public function test_an_invoice_keeps_no_request_input(): void
    {
        $this->boot();
        try {
            $player = $this->user('player');
            user()->setCurrentUser($player);
            $request = FluteRequest::create('/wire', 'POST', [
                '_csrf_token' => 'phpunit-token',
                'agree' => '1',
                'amount' => '42',
                'gateway' => TransferGateway::ID,
            ]);
            $request->setSession(new Session(new MockArraySessionStorage()));
            app()->bind(FluteRequest::class, $request);
            app(RequestStack::class)->push($request);

            $invoice = payments()->processor()->createInvoice(TransferGateway::ID, 42);
            $this->created[] = $invoice;

            self::assertSame(
                ['fee' => 0],
                json_decode((string) $this->row($invoice)['additional'], true),
                'only the fee stamp: no CSRF token, consent or form field in the row',
            );
        } finally {
            $this->cleanUp();
        }
    }

    public function test_the_announcement_reaches_the_bots_through_the_queue(): void
    {
        $this->boot();
        try {
            config()->set('app.telegram_bot_token', '123:phpunit');
            $before = (int) db()->select()->from('queue_jobs')->count();
            // Someone who reviews transfers: the announcement goes to the holders of the right.
            $this->staff();
            [, $invoice] = $this->submitted();
            $jobs = db()
                ->select()
                ->from('queue_jobs')
                ->where('type', \Flute\Core\Moderation\Bots\InboxBotsJob::class)
                ->fetchAll();
            self::assertGreaterThan(
                $before,
                (int) db()->select()->from('queue_jobs')->count(),
                'no messenger is called inside the request',
            );
            self::assertStringContainsString((string) $invoice->id, (string) end($jobs)['payload']);
            db()
                ->delete('queue_jobs')
                ->where('type', \Flute\Core\Moderation\Bots\InboxBotsJob::class)
                ->run();
        } finally {
            $this->cleanUp();
        }
    }

    public function test_the_details_table_is_posted_as_repeater_rows_and_checked(): void
    {
        $this->boot();
        try {
            $settings = [
                'methods' => [
                    [
                        'kind' => 'sbp',
                        'bank' => 'Сбер',
                        'details' => '+7 900 000-00-00',
                        'holder' => '',
                        'min' => '',
                        'max' => '',
                        '_order' => '2',
                    ],
                    [
                        'kind' => 'card',
                        'bank' => '',
                        'details' => '2200 1',
                        'holder' => '',
                        'min' => '10',
                        'max' => '',
                        '_order' => '1',
                    ],
                    [
                        'kind' => 'card',
                        'bank' => '',
                        'details' => '',
                        'holder' => '',
                        'min' => '',
                        'max' => '',
                        '_order' => '3',
                    ],
                ],
            ];
            self::assertSame([], DriverFields::rows(TransferGateway::ID, $settings));
            self::assertSame(
                ['2200 1', '+7 900 000-00-00'],
                array_column($settings['methods'], 'details'),
                'blank rows dropped, order kept',
            );

            $bad = ['methods' => [['kind' => 'bitcoin', 'details' => 'x']]];
            self::assertArrayHasKey('settings__methods', DriverFields::rows(TransferGateway::ID, $bad));

            $form = DriverFields::fromDefinition(app(TransferGateway::class)->definition(), $settings);
            self::assertInstanceOf(\Flute\Admin\UI\Form\Fields\Repeater::class, $form[0]);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_a_guest_does_not_see_the_details_when_only_members_may_pay(): void
    {
        $this->boot();
        try {
            [, $invoice] = $this->invoice();
            $invoice->payer = null;
            $invoice->save();

            $this->expectException(PaymentException::class);
            app(\Flute\Core\Modules\Payments\Gateway\GatewayCheckout::class)->start($invoice, $this->gateway());
        } finally {
            $this->cleanUp();
        }
    }

    public function test_proof_moves_the_request_to_the_queue_and_only_the_owner_and_staff_read_it(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->invoice();
            user()->setCurrentUser($player);

            app(TransferReviews::class)->submit($invoice, $this->gateway(), $this->png());

            $row = $this->row($invoice);
            self::assertSame('review', $row['status']);
            $proof = TransferReviews::proof($this->fresh($invoice));
            self::assertNotNull($proof);
            self::assertTrue(app(PrivateFiles::class)->disk()->exists($proof['path']));

            $staff = $this->staff();
            $page = app(Inbox::class)->page(new InboxQuery(Actor::fromUser($staff), ReviewQueue::KEY));
            self::assertContains((string) $invoice->id, array_map(static fn($i) => $i->id, $page->items));
            $item = app(Inbox::class)->item(ReviewQueue::KEY, (string) $invoice->id, Actor::fromUser($staff));
            self::assertSame('image', $item?->evidence[0]->kind);

            self::assertNull(
                app(Inbox::class)->item(
                    ReviewQueue::KEY,
                    (string) $invoice->id,
                    Actor::fromUser($this->user('stranger')),
                ),
                'the queue is closed to an account without the right',
            );

            user()->setCurrentUser($this->user('stranger'));
            self::assertSame(
                403,
                (new TransferProofController())
                    ->show($invoice->transactionId)
                    ->getStatusCode(),
            );
            user()->setCurrentUser($player);
            self::assertSame(
                200,
                (new TransferProofController())
                    ->show($invoice->transactionId)
                    ->getStatusCode(),
            );

            user()->clearCurrentUser();
            parse_str(
                (string) parse_url(TransferProofController::signedUrl($invoice->transactionId), PHP_URL_QUERY),
                $q,
            );
            $this->request('/payment/x/proof', ['e' => $q['e'], 's' => $q['s']], 'GET');
            self::assertSame(
                200,
                (new TransferProofController())
                    ->show($invoice->transactionId)
                    ->getStatusCode(),
            );
            $this->request('/payment/x/proof', ['e' => $q['e'], 's' => str_repeat('0', 64)], 'GET');
            self::assertSame(
                401,
                (new TransferProofController())
                    ->show($invoice->transactionId)
                    ->getStatusCode(),
            );

            user()->setCurrentUser($player);
            [, $second] = $this->invoice($player);
            try {
                app(TransferReviews::class)->submit($second, $this->gateway(), $this->png());
                self::fail('a second open request is refused');
            } catch (PaymentException $e) {
                self::assertStringContainsString('1', $e->getMessage());
            }
        } finally {
            $this->cleanUp();
        }
    }

    public function test_a_file_that_is_not_an_image_or_pdf_is_refused(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->invoice();
            user()->setCurrentUser($player);
            $path = tempnam(sys_get_temp_dir(), 'proof');
            file_put_contents($path, "<?php echo 'x';");

            try {
                app(TransferReviews::class)->submit(
                    $invoice,
                    $this->gateway(),
                    new UploadedFile($path, 'r.png', 'image/png', null, true),
                );
                self::fail('a script named .png is not a proof');
            } catch (PaymentException $e) {
                self::assertStringContainsString('2', $e->getMessage(), 'the refusal names the size limit');
            }
            self::assertNotSame('review', $this->row($invoice)['status']);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_confirm_credits_once_and_never_by_the_owner(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            $staff = $this->staff();

            try {
                app(TransferReviews::class)->confirm($this->fresh($invoice), $player);
                self::fail('a player without the right cannot confirm');
            } catch (PaymentException $e) {
                self::assertSame(__('def.action_forbidden'), $e->getMessage());
            }

            $colleague = $this->staff();
            [, $own] = $this->invoice($colleague);
            user()->setCurrentUser($colleague);
            app(TransferReviews::class)->submit($own, $this->gateway(), $this->png());
            user()->clearCurrentUser();
            try {
                app(TransferReviews::class)->confirm($this->fresh($own), $colleague);
                self::fail('nobody confirms their own transfer');
            } catch (PaymentException $e) {
                self::assertSame(__('lk.transfer.not_own'), $e->getMessage());
            }

            $row = $this->row($invoice);
            self::assertSame('review', $row['status'] ?? null, 'still in review: ' . json_encode($row));
            app(TransferReviews::class)->confirm($this->fresh($invoice), $staff);
            try {
                app(TransferReviews::class)->confirm($this->fresh($invoice), $this->staff());
                self::fail('a second press does not credit again');
            } catch (PaymentException $e) {
                self::assertSame(__('lk.transfer.already_decided'), $e->getMessage());
            }

            self::assertSame(1, (int) $this->row($invoice)['is_paid']);
            self::assertSame(42.0, $this->balance($player));
            self::assertCount(1, db()->select()->from('balance_histories')->where('user_id', $player->id)->fetchAll());
            self::assertNotEmpty(
                db()
                    ->select()
                    ->from('audit_logs')
                    ->where('action', 'admin.payment.invoice_marked_paid')
                    ->where('entity_id', (string) $invoice->id)
                    ->fetchAll(),
            );
        } finally {
            $this->cleanUp();
        }
    }

    public function test_two_staff_at_once_credit_once(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            $out = $this->race($invoice, [
                [$this->staff(), 'confirm'],
                [$this->staff(), 'confirm'],
                [$this->staff(), 'reject'],
            ]);

            self::assertCount(1, array_filter($out, static fn(string $o): bool => $o === 'ok'), implode(' | ', $out));
            $row = $this->row($invoice);
            if ((int) $row['is_paid'] === 1) {
                self::assertSame(42.0, $this->balance($player));
            } else {
                self::assertSame('failed', $row['status']);
                self::assertSame(0.0, $this->balance($player));
            }
            self::assertLessThanOrEqual(
                1,
                count(db()->select()->from('balance_histories')->where('user_id', $player->id)->fetchAll()),
            );
        } finally {
            $this->cleanUp();
        }
    }

    public function test_reject_keeps_the_balance_and_tells_the_player_why(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            app(TransferReviews::class)->reject($this->fresh($invoice), $this->staff(), 'Перевод не найден');

            $row = $this->row($invoice);
            self::assertSame('failed', $row['status']);
            self::assertSame(0, (int) $row['is_paid']);
            self::assertSame(0.0, $this->balance($player));
            self::assertStringContainsString('Перевод не найден', (string) $row['additional']);
            self::assertNotEmpty(db()->select()->from('notifications')->where('user_id', $player->id)->fetchAll());

            user()->setCurrentUser($player);
            $html = (new PaymentsViewController())
                ->processPayment($invoice->transactionId)
                ->getContent();
            self::assertStringContainsString('Перевод не найден', $html);
        } finally {
            $this->cleanUp();
        }
    }

    public function test_a_person_signed_in_confirms_the_login_before_crediting_and_a_bot_button_does_not(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            $staff = $this->staff();
            config()->set('auth.step_up_enabled', true);
            session()->set('user_id', $staff->id);
            user()->setCurrentUser($staff);

            try {
                app(Inbox::class)->run(
                    ReviewQueue::KEY,
                    (string) $invoice->id,
                    'confirm',
                    Actor::fromUser($staff),
                    new FluteRequest(),
                );
                self::fail('a credit from the site needs the login confirmed');
            } catch (\Flute\Core\Exceptions\ElevationRequiredException) {
                self::addToAssertionCount(1);
            }
            self::assertSame(0, (int) $this->row($invoice)['is_paid']);
            self::assertSame('review', $this->row($invoice)['status'] ?? null, 'the claim is not taken');

            session()->set(\Flute\Core\Authorization\ElevationService::PROVED_KEY, time());
            app(Inbox::class)->run(
                ReviewQueue::KEY,
                (string) $invoice->id,
                'confirm',
                Actor::fromUser($staff),
                new FluteRequest(),
            );
            self::assertSame(1, (int) $this->row($invoice)['is_paid'], 'the login confirmed: credited');
            self::assertSame(42.0, $this->balance($player));

            [$other, $next] = $this->submitted();
            session()->remove(\Flute\Core\Authorization\ElevationService::PROVED_KEY);
            session()->remove('user_id');
            user()->clearCurrentUser();
            $args = ['s' => ReviewQueue::KEY, 'i' => (string) $next->id, 'a' => 'confirm'];
            app(InboxCommand::class)->handle(new BotRequest(BotRequest::TELEGRAM, $staff, '1', 'inbox', $args, 'go'));
            self::assertSame(1, (int) $this->row($next)['is_paid'], 'a bot button has no session to confirm');
            self::assertSame(42.0, $this->balance($other));
        } finally {
            $this->cleanUp();
        }
    }

    public function test_bot_buttons_ask_to_confirm_then_credit(): void
    {
        $this->boot();
        try {
            [$player, $invoice] = $this->submitted();
            $staff = $this->staff();
            $command = app(InboxCommand::class);
            $args = ['s' => ReviewQueue::KEY, 'i' => (string) $invoice->id, 'a' => 'confirm'];

            $card = InboxCommand::card(
                ReviewQueue::KEY,
                app(ReviewQueue::class)->record($this->fresh($invoice), signed: true),
                'q',
            );
            self::assertNotNull($card->image);
            self::assertStringContainsString('&s=', (string) $card->image);

            $ask = $command->handle(
                new BotRequest(BotRequest::TELEGRAM, $staff, '1', 'inbox', $args, InboxCommand::ACT),
            );
            self::assertSame(0, (int) $this->row($invoice)['is_paid'], 'the first press only asks');
            self::assertNotEmpty($ask->buttons);

            $stranger = $command->handle(
                new BotRequest(BotRequest::TELEGRAM, $this->user('stranger'), '2', 'inbox', $args, 'go'),
            );
            self::assertSame(0, (int) $this->row($invoice)['is_paid'], 'an account without the right runs nothing');
            self::assertSame('warn', $stranger->tone);

            $command->handle(new BotRequest(BotRequest::TELEGRAM, $staff, '1', 'inbox', $args, 'go'));
            self::assertSame(1, (int) $this->row($invoice)['is_paid']);
            self::assertSame(42.0, $this->balance($player));

            $reject = ['s' => ReviewQueue::KEY, 'i' => (string) $invoice->id, 'a' => 'reject'];
            $late = $command->handle(
                new BotRequest(BotRequest::TELEGRAM, $staff, '1', 'inbox', $reject, InboxCommand::ACT),
            );
            self::assertSame('warn', $late->tone, 'a decided record is gone');
        } finally {
            $this->cleanUp();
        }
    }

    private function boot(): App
    {
        $app = $this->bootApp('/payment/x', 'POST');
        $app->get(DatabaseConnection::class)->getOrm();
        // A bot is handed absolute links; the shipped config leaves the site address empty.
        config()->set('app.url', 'https://flute.test');
        $this->tag = bin2hex(random_bytes(4));
        $this->request('/payment/x', [], 'POST');

        $gateway = new PaymentGateway();
        $gateway->name = 'PHPUnit transfer ' . $this->tag;
        $gateway->adapter = TransferGateway::ID;
        $gateway->enabled = true;
        $gateway->fee = 0.0;
        $gateway->bonus = 0.0;
        $gateway->setSettings([
            'methods' => [
                [
                    'kind' => 'card',
                    'bank' => 'Т-Банк',
                    'details' => '2200 0000 0000 0001',
                    'holder' => 'Иван И.',
                    'min' => null,
                    'max' => 1000,
                ],
                [
                    'kind' => 'wallet',
                    'bank' => '',
                    'details' => '4100 big only',
                    'holder' => '',
                    'min' => 500,
                    'max' => null,
                ],
            ],
            'pay_minutes' => 30,
            'tail' => true,
            'max_open' => 1,
            'per_day' => 5,
            'max_file_mb' => 2,
            'members_only' => true,
        ]);
        db()->delete('payment_gateways')->where('adapter', TransferGateway::ID)->run();
        $gateway->save();
        $this->created[] = $gateway;

        return $app;
    }

    private function gateway(): PaymentGateway
    {
        return PaymentGateway::findOne(['adapter' => TransferGateway::ID]);
    }

    /** @return array{0: User, 1: PaymentInvoice} */
    private function invoice(?User $player = null): array
    {
        $player ??= $this->user('player');
        $invoice = new PaymentInvoice();
        $invoice->user = $player;
        $invoice->payer = $player;
        $invoice->gateway = TransferGateway::ID;
        $invoice->transactionId = 'phpunit_tr_' . bin2hex(random_bytes(6));
        $invoice->amount = 42.0;
        $invoice->originalAmount = 42.0;
        $invoice->promoCode = null;
        $invoice->currency = null;
        $invoice->isPaid = false;
        $invoice->save();
        $this->created[] = $invoice;

        return [$player, $invoice];
    }

    /** @return array{0: User, 1: PaymentInvoice} */
    private function submitted(?User $player = null): array
    {
        [$player, $invoice] = $this->invoice($player);
        user()->setCurrentUser($player);
        app(TransferReviews::class)->submit($invoice, $this->gateway(), $this->png());
        user()->clearCurrentUser();

        return [$player, $invoice];
    }

    private function fresh(PaymentInvoice $invoice): PaymentInvoice
    {
        return PaymentInvoice::query()->load(['user', 'payer'])->where('id', $invoice->id)->fetchOne() ?? $invoice;
    }

    private function png(): UploadedFile
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 120, 200));
        $path = tempnam(sys_get_temp_dir(), 'proof');
        imagepng($image, $path);

        return new UploadedFile($path, 'receipt.png', 'image/png', null, true);
    }

    private function user(string $kind): User
    {
        $user = new User();
        $user->name = 'PHPUnit ' . $kind;
        $user->email = 'phpunit_tr_' . $kind . '_' . bin2hex(random_bytes(4)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();
        $this->created[] = $user;

        return $user;
    }

    private function staff(): User
    {
        $permission = Permission::query()->where(['name' => TransferReviews::PERMISSION])->fetchOne();
        if (!$permission instanceof Permission) {
            $permission = new Permission();
            $permission->name = TransferReviews::PERMISSION;
            $permission->desc = TransferReviews::PERMISSION;
            $permission->save();
        }
        $role = new Role();
        $role->name = 'phpunit_tr_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->addPermission($permission);
        $role->save();
        $this->created[] = $role;

        $user = $this->user('staff');
        $user->addRole($role);
        $user->save();

        return $user;
    }

    /** @param array<string, string> $query */
    private function request(string $uri, array $query, string $method): void
    {
        $request = FluteRequest::create($uri, $method, $query, server: ['REMOTE_ADDR' => '198.51.100.31']);
        $request->setSession(new Session(new MockArraySessionStorage()));
        app()->bind(FluteRequest::class, $request);
        app(RequestStack::class)->push($request);
    }

    /**
     * @param list<array{0: User, 1: string}> $decisions
     * @return list<string>
     */
    private function race(PaymentInvoice $invoice, array $decisions): array
    {
        $startAt = (string) ( microtime(true) + 2.5 );
        $procs = [];
        $pipes = [];
        foreach ($decisions as $i => [$staff, $action]) {
            $procs[$i] = proc_open(
                [
                    PHP_BINARY,
                    __DIR__ . '/Fixtures/transfer-review-race-worker.php',
                    $startAt,
                    (string) $invoice->id,
                    (string) $staff->id,
                    $action,
                ],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }
        $out = [];
        foreach ($procs as $i => $proc) {
            $out[$i] = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            if ($out[$i] === '') {
                $out[$i] = 'no output: ' . $err;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function row(PaymentInvoice $invoice): array
    {
        return db()->select()->from('payment_invoices')->where('id', $invoice->id)->run()->fetch();
    }

    private function balance(User $user): float
    {
        return round((float) db()->select('balance')->from('users')->where('id', $user->id)->run()->fetchColumn(), 2);
    }

    private function cleanUp(): void
    {
        user()->clearCurrentUser();
        foreach (array_reverse($this->created) as $row) {
            try {
                if ($row instanceof PaymentInvoice) {
                    $id = db()
                        ->select('id')
                        ->from('payment_invoices')
                        ->where('transaction_id', $row->transactionId)
                        ->run()
                        ->fetchColumn();
                    app(PrivateFiles::class)->disk()->delete('payments/proofs/' . $row->transactionId . '.img');
                    db()
                        ->delete('audit_logs')
                        ->where('entity', 'payment.invoice')
                        ->where('entity_id', (string) $id)
                        ->run();
                    db()->delete('payment_invoices')->where('transaction_id', $row->transactionId)->run();
                } elseif ($row instanceof User) {
                    foreach (['balance_histories', 'notifications'] as $table) {
                        db()->delete($table)->where('user_id', $row->id)->run();
                    }
                    db()->delete('user_roles')->where('user_id', $row->id)->run();
                    db()->delete('users')->where('id', $row->id)->run();
                } else {
                    $row->delete();
                }
            } catch (\Throwable $e) {
                fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
            }
        }
    }
}
