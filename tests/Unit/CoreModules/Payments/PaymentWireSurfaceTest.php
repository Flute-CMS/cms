<?php

declare(strict_types = 1);

/*
 * Payment wire purchase and promo: throttle first, server-side amount recompute, promo checked against the session user,
 * terms gate, auth-only surface, named actions only.
 */

namespace Flute\Core\Modules\Payments\Wire {
    // Records throttle keys so tests can assert the rate-limit guard ran.
    $GLOBALS['__lk_throttle_calls'] = [];
    $GLOBALS['__lk_promo_validate_calls'] = [];
    $GLOBALS['__lk_invoices'] = [];
    $GLOBALS['__lk_config'] = ['lk.max_single_amount' => 1000000, 'lk.oferta_view' => false];
    $GLOBALS['__lk_validator_ok'] = true;
    $GLOBALS['__lk_promo_result'] = ['type' => 'amount', 'value' => 10, 'message' => 'ok'];
    $GLOBALS['__lk_promo_throws'] = null;
    $GLOBALS['__lk_user_id'] = 42;

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $GLOBALS['__lk_config'][$key] ?? $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\throttle')) {
        function throttle(string $key): void
        {
            $GLOBALS['__lk_throttle_calls'][] = $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\validator')) {
        function validator(): object
        {
            return new class() {
                public function validate(array $data, array $rules): bool
                {
                    return (bool) $GLOBALS['__lk_validator_ok'];
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return new class() {
                public function getCurrentUser(): object
                {
                    return (object) ['id' => $GLOBALS['__lk_user_id']];
                }

                public function isLoggedIn(): bool
                {
                    return $GLOBALS['__lk_user_id'] !== null;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\payments')) {
        function payments(): object
        {
            return new class() {
                public function promo(): object
                {
                    return new class() {
                        public function validate(
                            ?string $code,
                            int $userId,
                            float $amount,
                            bool $lock = false,
                            string $currency = '',
                        ): array {
                            $GLOBALS['__lk_promo_validate_calls'][] = [
                                'code' => $code,
                                'userId' => $userId,
                                'amount' => $amount,
                                'currency' => $currency,
                            ];

                            if ($GLOBALS['__lk_promo_throws'] !== null) {
                                throw $GLOBALS['__lk_promo_throws'];
                            }

                            return $GLOBALS['__lk_promo_result'];
                        }
                    };
                }

                public function processor(): object
                {
                    return new class() {
                        public function createInvoice(
                            $gateway,
                            $amount,
                            $promo,
                            $currency,
                            $recipient = null,
                            $recipientSource = null,
                        ): object {
                            $GLOBALS['__lk_invoices'][] = compact(
                                'gateway',
                                'amount',
                                'promo',
                                'currency',
                                'recipient',
                                'recipientSource',
                            );

                            return (object) ['transactionId' => 'tx-test-123'];
                        }
                    };
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path): string
        {
            return $path;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class() {
                public function error($e): void
                {
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return false;
        }
    }
}

// PaymentAuditor calls the unqualified logs(): stubbed in-namespace so this file never depends on another suite's global.
namespace Flute\Admin\Packages\Payment\Support {
    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): object
        {
            return new class() {
                public function __call(string $name, array $args): void
                {
                }
            };
        }
    }
}

namespace Flute\Core\Modules\Payments\Recipients {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $GLOBALS['__rcp_config'][$key] ?? $default;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\session')) {
        function session(): object
        {
            return new class() {
                public function get(string $key, mixed $default = null): mixed
                {
                    return $GLOBALS['__lk_session'][$key] ?? $default;
                }

                public function set(string $key, mixed $value): void
                {
                    $GLOBALS['__lk_session'][$key] = $value;
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Payments {
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Modules\Payments\Contracts\PaymentRecipientResolver;
    use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
    use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
    use Flute\Core\Modules\Payments\Wire\PaymentAmountResolver;
    use Flute\Core\Modules\Payments\Wire\PaymentWireServiceProvider;
    use Flute\Core\Modules\Payments\Wire\PaymentWireSurface;
    use Flute\Core\Modules\Payments\Wire\PurchaseAction;
    use Flute\Core\Modules\Payments\Wire\ValidatePromoAction;
    use Flute\Core\Surfaces\SurfaceKeys;
    use Flute\Core\Surfaces\SurfaceRegistry;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;

    final class PaymentWireSurfaceTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            parent::setUp();

            $GLOBALS['__lk_throttle_calls'] = [];
            $GLOBALS['__lk_promo_validate_calls'] = [];
            $GLOBALS['__lk_invoices'] = [];
            $GLOBALS['__lk_config'] = ['lk.max_single_amount' => 1000000, 'lk.oferta_view' => false];
            $GLOBALS['__lk_validator_ok'] = true;
            $GLOBALS['__lk_promo_result'] = ['type' => 'amount', 'value' => 10, 'message' => 'ok'];
            $GLOBALS['__lk_promo_throws'] = null;
            $GLOBALS['__lk_user_id'] = 42;
        }

        protected function tearDown(): void
        {
            // Avoid leaking the per-namespace stub state into sibling suites.
            foreach ([
                '__lk_throttle_calls',
                '__lk_promo_validate_calls',
                '__lk_invoices',
                '__lk_config',
                '__lk_validator_ok',
                '__lk_promo_result',
                '__lk_promo_throws',
                '__lk_user_id',
                '__lk_session',
                '__rcp_config',
            ] as $key) {
                unset($GLOBALS[$key]);
            }

            parent::tearDown();
        }

        private function resolver(): PaymentAmountResolver
        {
            return new PaymentAmountResolver([
                'USD' => [
                    'exchange_rate' => 1.0,
                    'minimum' => 5.0,
                    'gateways' => [
                        'stripe' => ['fee' => 0.0, 'bonus' => 0.0, 'minimum' => 10.0],
                        'paypal' => ['fee' => 5.0, 'bonus' => 0.0, 'minimum' => null],
                    ],
                ],
            ]);
        }

        private function purchaseAction(): PurchaseAction
        {
            return new PurchaseAction($this->resolver());
        }

        private function ctx(array $input): PageContext
        {
            return PageContext::permissive($input);
        }

        public function test_purchase_throttles_before_creating_invoice(): void
        {
            $this->purchaseAction()($this->ctx(['gateway' => 'stripe', 'currency' => 'USD', 'amount' => '50']));

            self::assertContains('lk_purchase', $GLOBALS['__lk_throttle_calls']);
        }

        public function test_validate_promo_throttles_with_dedicated_key(): void
        {
            ( new ValidatePromoAction($this->resolver()) )($this->ctx([
                'promoCode' => 'SUMMER',
                'amount' => '50',
                'currency' => 'USD',
            ]));

            self::assertContains('lk_validate_promo', $GLOBALS['__lk_throttle_calls']);
        }

        public function test_percentage_promo_preview_is_taken_from_the_invoice_amount_like_the_credit(): void
        {
            $GLOBALS['__lk_promo_result'] = ['type' => 'percentage', 'value' => 10, 'message' => 'ok'];
            $resolver = new PaymentAmountResolver([
                'USD' => [
                    'exchange_rate' => 2.0,
                    'minimum' => 0.0,
                    'gateways' => ['bonused' => ['fee' => 0.0, 'bonus' => 10.0, 'minimum' => null]],
                ],
            ]);

            $result = ( new ValidatePromoAction($resolver) )($this->ctx([
                'promoCode' => 'SUMMER',
                'amount' => '100',
                'currency' => 'USD',
                'gateway' => 'bonused',
            ]));

            // The invoice holds 200; the credit adds 10% of that, not of 200 + the gateway's 20.
            $payload = $result->operations()[0]['payload'];
            self::assertSame(20.0, $payload['bonus']);
        }

        public function test_purchase_rejects_amount_below_effective_gateway_minimum(): void
        {
            // stripe gateway minimum is 10 > currency minimum 5; 7 must be rejected.
            $result = $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '7',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices'], 'No invoice may be created below minimum.');
            self::assertSame('flute:form.errors', $result->operations()[0]['event']);
        }

        public function test_purchase_ignores_client_supplied_amount_to_pay_and_uses_server_amount(): void
        {
            // Body carries a forged tiny amountToPay; the server must bill the real amount.
            $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'amountToPay' => '1',
                'amountToReceive' => '9999',
            ]));

            self::assertCount(1, $GLOBALS['__lk_invoices']);
            self::assertSame(50.0, $GLOBALS['__lk_invoices'][0]['amount']);
        }

        public function test_purchase_rejects_unknown_currency_gateway_pair(): void
        {
            $result = $this->purchaseAction()($this->ctx([
                'gateway' => 'bitcoin',
                'currency' => 'USD',
                'amount' => '50',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices']);
        }

        public function test_purchase_validates_promo_with_session_user_id(): void
        {
            $GLOBALS['__lk_user_id'] = 99;

            $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'promoCode' => 'SUMMER',
                'userId' => '1', // attacker-supplied id must be ignored
            ]));

            self::assertNotEmpty($GLOBALS['__lk_promo_validate_calls']);
            self::assertSame(99, $GLOBALS['__lk_promo_validate_calls'][0]['userId']);
            self::assertSame(50.0, $GLOBALS['__lk_promo_validate_calls'][0]['amount']);
            // The promo minimum is in the payment currency, so its message names it (not the balance unit).
            self::assertSame('USD', $GLOBALS['__lk_promo_validate_calls'][0]['currency']);
        }

        public function test_purchase_surfaces_promo_failure_as_field_error_and_creates_no_invoice(): void
        {
            $GLOBALS['__lk_promo_throws'] = new PaymentPromoException('lk.promo_not_found');

            $result = $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'promoCode' => 'BAD',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices']);
            $op = $result->operations()[0];
            self::assertSame('flute:form.errors', $op['event']);
            self::assertArrayHasKey('promoCode', $op['payload']['errors']);
        }

        public function test_purchase_requires_agreement_when_oferta_enabled(): void
        {
            $GLOBALS['__lk_config']['lk.oferta_view'] = true;

            $result = $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'agree' => '0',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices']);
            self::assertArrayHasKey('agree', $result->operations()[0]['payload']['errors']);
        }

        public function test_purchase_succeeds_when_oferta_agreed(): void
        {
            $GLOBALS['__lk_config']['lk.oferta_view'] = true;

            $result = $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'agree' => 'true',
            ]));

            self::assertTrue($result->isOk());
            self::assertCount(1, $GLOBALS['__lk_invoices']);
            self::assertSame('tx-test-123', $this->redirectTx($result));
        }

        public function test_purchase_rejects_array_amount_payload(): void
        {
            $result = $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => ['50'],
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices']);
        }

        private function guestPurchaseAction(): PurchaseAction
        {
            $recipient = new User();
            $recipient->id = 1194;
            $recipient->name = 'Designer';

            $resolver = new class($recipient) implements PaymentRecipientResolver {
                public function __construct(
                    private User $user,
                ) {
                }

                public function key(): string
                {
                    return 'steam';
                }

                public function label(): string
                {
                    return 'Steam';
                }

                public function icon(): string
                {
                    return 'si.brands.steam';
                }

                public function placeholder(): string
                {
                    return '';
                }

                public function hint(): ?string
                {
                    return null;
                }

                public function normalize(string $input): ?string
                {
                    return ctype_digit($input) ? $input : null;
                }

                public function resolve(string $normalized): ?User
                {
                    return $normalized === '76561198000000101' ? $this->user : null;
                }
            };

            $registry = new SurfaceRegistry();
            $registry->add(SurfaceKeys::PAYMENT_RECIPIENT, $resolver);
            $GLOBALS['__rcp_config'] = ['lk.guest_topup' => true];
            $GLOBALS['__lk_session'] = [];
            $GLOBALS['__lk_user_id'] = null;

            return new PurchaseAction($this->resolver(), new PaymentRecipients($registry));
        }

        public function test_guest_purchase_credits_the_resolved_recipient_and_remembers_the_invoice(): void
        {
            $result = $this->guestPurchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'promoCode' => 'BONUS',
                'recipientType' => 'steam',
                'recipient' => '76561198000000101',
            ]));

            self::assertTrue($result->isOk());
            self::assertCount(1, $GLOBALS['__lk_invoices']);
            self::assertSame(1194, $GLOBALS['__lk_invoices'][0]['recipient']->id);
            self::assertSame('steam:76561198000000101', $GLOBALS['__lk_invoices'][0]['recipientSource']);
            // The promo belongs to the credited account, not to the anonymous payer.
            self::assertSame(1194, $GLOBALS['__lk_promo_validate_calls'][0]['userId']);
            self::assertSame(['tx-test-123'], $GLOBALS['__lk_session']['lk.guest_invoices']);
        }

        public function test_guest_purchase_with_an_unknown_identifier_creates_no_invoice(): void
        {
            $result = $this->guestPurchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'recipientType' => 'steam',
                'recipient' => '76561198000000102',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices']);
        }

        public function test_guest_purchase_is_refused_when_guest_top_up_is_off(): void
        {
            $action = $this->guestPurchaseAction();
            $GLOBALS['__rcp_config'] = [];

            $result = $action($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'recipientType' => 'steam',
                'recipient' => '76561198000000101',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame([], $GLOBALS['__lk_invoices']);
        }

        public function test_signed_in_purchase_ignores_a_recipient_in_the_request(): void
        {
            $this->purchaseAction()($this->ctx([
                'gateway' => 'stripe',
                'currency' => 'USD',
                'amount' => '50',
                'recipientType' => 'steam',
                'recipient' => '76561198000000101',
            ]));

            self::assertNull($GLOBALS['__lk_invoices'][0]['recipient']);
        }

        public function test_surface_rejects_guests(): void
        {
            $GLOBALS['__lk_user_id'] = null;

            self::assertFalse(( new PaymentWireSurface() )->authorize($this->ctx([])));
        }

        public function test_surface_authorizes_logged_in_users(): void
        {
            self::assertTrue(( new PaymentWireSurface() )->authorize($this->ctx([])));
        }

        public function test_surface_exposes_only_named_actions(): void
        {
            $registry = ( new PaymentWireSurface() )->actions($this->ctx([]));

            self::assertTrue($registry->has('purchase'));
            self::assertTrue($registry->has('promo'));
            self::assertTrue($registry->has('recalc'));
            self::assertFalse($registry->has('mount'));
            self::assertFalse($registry->has('loadCurrenciesAndGateways'));
        }

        public function test_surface_renders_no_fragments(): void
        {
            self::assertNull(( new PaymentWireSurface() )->renderFragment('anything', $this->ctx([])));
        }

        public function test_registration_provider_boot_registers_surface_unconditionally(): void
        {
            $boot = new ReflectionMethod(PaymentWireServiceProvider::class, 'boot');
            $source = file_get_contents((string) $boot->getDeclaringClass()->getFileName());

            self::assertStringNotContainsString("config('wire.public_native', false)", (string) $source);
            self::assertStringContainsString('PaymentWireSurface::class', (string) $source);
        }

        public function test_wire_config_has_no_public_native_gate(): void
        {
            $config = self::loadConfigWithoutEnv('config/wire.php', 'WIRE_PUBLIC_NATIVE');

            self::assertIsArray($config);
            self::assertArrayNotHasKey('public_native', $config);
        }

        private function redirectTx(ActionResult $result): string
        {
            $redirect = $result->getRedirect() ?? '';

            return str_contains($redirect, 'tx-test-123') ? 'tx-test-123' : $redirect;
        }
    }
}
