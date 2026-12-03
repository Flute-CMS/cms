<?php

declare(strict_types = 1);

/** Top-up recipients: money goes through PaymentCreditor, which credits `$invoice->user`, the recipient picked here. */

namespace Flute\Core\Modules\Payments\Recipients {
    $GLOBALS['__rcp_config'] = [];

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
}

namespace Flute\Tests\Unit\CoreModules\Payments {
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Modules\Payments\Contracts\PaymentRecipientResolver;
    use Flute\Core\Modules\Payments\Exceptions\PaymentRecipientException;
    use Flute\Core\Modules\Payments\Exceptions\PaymentValidationException;
    use Flute\Core\Modules\Payments\Recipients\AccountRecipientResolver;
    use Flute\Core\Modules\Payments\Recipients\PaymentRecipients;
    use Flute\Core\Modules\Payments\Recipients\SteamRecipientResolver;
    use Flute\Core\Surfaces\SurfaceKeys;
    use Flute\Core\Surfaces\SurfaceRegistry;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class PaymentRecipientsTest extends TestCase
    {
        protected function setUp(): void
        {
            $GLOBALS['__rcp_config'] = [];
        }

        private function user(int $id, string $name = 'Kestrel', bool $temporary = false): User
        {
            $user = new User();
            $user->id = $id;
            $user->name = $name;
            $user->isTemporary = $temporary;

            return $user;
        }

        /** @param array<string, ?User> $accounts normalized value => user */
        private function resolver(string $key, array $accounts, ?string $throwFor = null): PaymentRecipientResolver
        {
            return new class($key, $accounts, $throwFor) implements PaymentRecipientResolver {
                public function __construct(
                    private string $key,
                    private array $accounts,
                    private ?string $throwFor,
                ) {
                }

                public function key(): string
                {
                    return $this->key;
                }

                public function label(): string
                {
                    return ucfirst($this->key);
                }

                public function icon(): string
                {
                    return 'sl.linear.user';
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
                    return preg_match('/^[a-z0-9]+$/i', $input) ? strtolower($input) : null;
                }

                public function resolve(string $normalized): ?User
                {
                    if ($normalized === $this->throwFor) {
                        throw new PaymentRecipientException('custom reason');
                    }

                    return $this->accounts[$normalized] ?? null;
                }
            };
        }

        private function recipients(PaymentRecipientResolver ...$resolvers): PaymentRecipients
        {
            $registry = new SurfaceRegistry();
            foreach ($resolvers as $i => $resolver) {
                $registry->add(SurfaceKeys::PAYMENT_RECIPIENT, $resolver, $i);
            }

            return new PaymentRecipients($registry);
        }

        public function test_registry_lists_resolvers_by_key_in_order_and_first_key_wins(): void
        {
            $first = $this->resolver('steam', []);
            $recipients = $this->recipients($first, $this->resolver('minecraft', []), $this->resolver('steam', []));

            self::assertSame(['steam', 'minecraft'], array_keys($recipients->resolvers()));
            self::assertSame($first, $recipients->resolvers()['steam']);
            self::assertSame(['steam', 'minecraft'], array_column($recipients->forView(), 'key'));
        }

        public function test_registry_ignores_providers_that_are_not_resolvers(): void
        {
            $registry = new SurfaceRegistry();
            $registry->add(SurfaceKeys::PAYMENT_RECIPIENT, new \stdClass());

            self::assertSame([], ( new PaymentRecipients($registry) )->resolvers());
        }

        public function test_guest_top_up_needs_the_setting_and_a_resolver(): void
        {
            $withResolver = $this->recipients($this->resolver('steam', []));
            self::assertFalse($withResolver->guestEnabled());

            $GLOBALS['__rcp_config']['lk.guest_topup'] = true;
            self::assertTrue($withResolver->guestEnabled());
            self::assertFalse($this->recipients()->guestEnabled());
        }

        public function test_resolve_returns_the_account_and_a_source_descriptor(): void
        {
            $kestrel = $this->user(7);
            $match = $this->recipients($this->resolver('steam', ['abc' => $kestrel]))->resolve('steam', '  ABC ');

            self::assertSame($kestrel, $match['user']);
            self::assertSame('steam:abc', $match['source']);
        }

        /** @return iterable<string, array{string, string, string}> */
        public static function failures(): iterable
        {
            yield 'unknown resolver' => ['nope', 'abc', 'lk.recipient.unknown_type'];
            yield 'empty input' => ['steam', '   ', 'lk.recipient.required'];
            yield 'bad format' => ['steam', 'not valid!', 'lk.recipient.invalid_format'];
            yield 'no account' => ['steam', 'missing', 'lk.recipient.not_found'];
            yield 'temporary account' => ['steam', 'temp', 'lk.recipient.not_found'];
            yield 'too long' => ['steam', str_repeat('a', 201), 'lk.recipient.invalid_format'];
            yield 'resolver reason' => ['steam', 'blocked', 'custom reason'];
        }

        #[DataProvider('failures')]
        public function test_resolve_fails_with_one_reason_on_the_recipient_field(
            string $type,
            string $input,
            string $message,
        ): void {
            $recipients = $this->recipients($this->resolver(
                'steam',
                ['temp' => $this->user(9, 'Tmp', true)],
                'blocked',
            ));

            try {
                $recipients->resolve($type, $input);
                self::fail('expected a recipient error');
            } catch (PaymentRecipientException $e) {
                self::assertInstanceOf(PaymentValidationException::class, $e);
                self::assertSame('recipient', $e->getField());
                self::assertSame($message, $e->getMessage());
            }
        }

        public function test_named_recipient_is_credited_and_the_signed_in_user_is_the_payer(): void
        {
            $recipient = $this->user(7);
            $payer = $this->user(3, 'Admin');

            self::assertSame([$recipient, $payer], PaymentRecipients::parties($recipient, $payer));
        }

        public function test_guest_payment_credits_the_recipient_and_has_no_payer(): void
        {
            $recipient = $this->user(7);

            [$credited, $payer] = PaymentRecipients::parties($recipient, null);

            self::assertSame($recipient, $credited);
            self::assertNull($payer);
        }

        public function test_without_a_recipient_the_payer_tops_up_themselves(): void
        {
            $me = $this->user(3, 'Admin');

            self::assertSame([$me, $me], PaymentRecipients::parties(null, $me));
        }

        public function test_a_guest_without_a_recipient_cannot_create_an_invoice(): void
        {
            $this->expectException(PaymentRecipientException::class);

            PaymentRecipients::parties(null, null);
        }

        public function test_mask_keeps_only_the_edges_of_a_name(): void
        {
            self::assertSame('Ke••••l', PaymentRecipients::mask('Kestrel'));
            self::assertSame('De••••r', PaymentRecipients::mask('Designer'));
            self::assertSame('Ан••я', PaymentRecipients::mask('Аня_я'));
            self::assertSame('B•••', PaymentRecipients::mask('Bob'));
            self::assertSame('•••', PaymentRecipients::mask('  '));
        }

        /** @return iterable<string, array{string, ?string}> */
        public static function steamInputs(): iterable
        {
            yield 'steamid64' => ['76561198000000101', '76561198000000101'];
            yield 'steam2 universe 1' => ['STEAM_1:1:19867186', '76561198000000101'];
            yield 'steam2 universe 0' => ['STEAM_0:1:19867186', '76561198000000101'];
            yield 'steam3 bracketed' => ['[U:1:39734373]', '76561198000000101'];
            yield 'steam3 bare' => ['U:1:39734373', '76561198000000101'];
            yield 'profile url' => ['https://steamcommunity.com/profiles/76561198000000101/', '76561198000000101'];
            yield 'padded' => ['  STEAM_1:1:19867186  ', '76561198000000101'];
            yield 'vanity url' => ['https://steamcommunity.com/id/kestrel', null];
            yield 'garbage' => ['hello', null];
            yield 'too short id64' => ['7656119800000', null];
        }

        #[DataProvider('steamInputs')]
        public function test_steam_resolver_normalizes_every_format_to_steamid64(string $input, ?string $expected): void
        {
            self::assertSame($expected, ( new SteamRecipientResolver() )->normalize($input));
        }

        /** @return iterable<string, array{string, ?string}> */
        public static function accountInputs(): iterable
        {
            yield 'login' => ['designer', 'login:designer'];
            yield 'numeric id' => ['1194', 'id:1194'];
            yield 'profile link by id' => ['https://site.test/profile/1194', 'id:1194'];
            yield 'profile link by uri' => ['https://site.test/profile/kestrel?tab=stats', 'uri:kestrel'];
            yield 'spaces' => ['two words', null];
            yield 'one char' => ['a', null];
        }

        #[DataProvider('accountInputs')]
        public function test_account_resolver_reads_login_id_and_profile_links(string $input, ?string $expected): void
        {
            self::assertSame($expected, ( new AccountRecipientResolver() )->normalize($input));
        }
    }
}
