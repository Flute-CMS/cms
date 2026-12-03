<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use DateTimeImmutable;
use Flute\Core\Modules\Payments\Gateway\Checkout;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class CheckoutTest extends FluteTestCase
{
    public function test_redirect(): void
    {
        $checkout = Checkout::redirect('https://pay.example.test/?o=1');

        self::assertSame(Checkout::REDIRECT, $checkout->kind);
        self::assertSame('https://pay.example.test/?o=1', $checkout->url);
        self::assertNull($checkout->externalId);
    }

    public function test_form(): void
    {
        $checkout = Checkout::form('https://pay.example.test/pay', ['sum' => '10.00', 'n' => 5]);

        self::assertSame(Checkout::FORM, $checkout->kind);
        self::assertSame('POST', $checkout->method);
        self::assertSame(['sum' => '10.00', 'n' => 5], $checkout->fields);
        self::assertSame('GET', Checkout::form('https://pay.example.test/pay', [], 'get')->method);
    }

    public function test_instructions(): void
    {
        $expires = new DateTimeImmutable('+15 minutes');
        $checkout = Checkout::instructions(
            [['label' => 'Entity', 'value' => '12345', 'copy' => true]],
            'qr-payload',
            $expires,
        );

        self::assertSame(Checkout::INSTRUCTIONS, $checkout->kind);
        self::assertSame('12345', $checkout->lines[0]['value']);
        self::assertSame('qr-payload', $checkout->qr);
        self::assertSame($expires, $checkout->expiresAt);
    }

    public function test_instructions_need_a_line_or_a_qr_but_not_both(): void
    {
        self::assertSame('qr-payload', Checkout::instructions([], 'qr-payload')->qr);
        self::assertSame([], Checkout::instructions([], 'qr-payload')->lines);
        self::assertNull(Checkout::instructions([['label' => 'IBAN', 'value' => 'X1']])->qr);
        self::assertSame(
            [['label' => 'IBAN', 'value' => 'X1']],
            Checkout::instructions(['iban' => ['label' => 'IBAN', 'value' => 'X1']])->lines,
        );
    }

    public function test_the_url_scheme_is_read_in_any_case(): void
    {
        self::assertSame('HTTPS://widget.example.test/w/1', Checkout::iframe('HTTPS://widget.example.test/w/1')->url);
    }

    public function test_iframe(): void
    {
        $checkout = Checkout::iframe('https://widget.example.test/w/1');

        self::assertSame(Checkout::IFRAME, $checkout->kind);
        self::assertSame('https://widget.example.test/w/1', $checkout->url);
    }

    public function test_external_id_returns_a_copy(): void
    {
        $checkout = Checkout::redirect('https://pay.example.test/');
        $withId = $checkout->externalId('pi_1');

        self::assertNull($checkout->externalId);
        self::assertSame('pi_1', $withId->externalId);
        self::assertSame($checkout->url, $withId->url);
    }

    /** @return iterable<string, array{0: callable(): Checkout}> */
    public static function invalid(): iterable
    {
        yield 'script url' => [static fn(): Checkout => Checkout::redirect('javascript:alert(1)')];
        yield 'relative url' => [static fn(): Checkout => Checkout::redirect('/lk')];
        yield 'empty url' => [static fn(): Checkout => Checkout::iframe('')];
        yield 'form method' => [static fn(): Checkout => Checkout::form('https://p.test/', [], 'PUT')];
        yield 'nested form field' => [static fn(): Checkout => Checkout::form('https://p.test/', ['a' => ['b']])];
        yield 'empty instructions' => [static fn(): Checkout => Checkout::instructions([])];
        yield 'empty qr and no lines' => [static fn(): Checkout => Checkout::instructions([], '')];
        yield 'line whose label is not text' => [
            static fn(): Checkout => Checkout::instructions([['label' => 1, 'value' => 'X1']]),
        ];
        yield 'line without a value' => [static fn(): Checkout => Checkout::instructions([['label' => 'IBAN']])];
        yield 'line that is not text' => [
            static fn(): Checkout => Checkout::instructions([
                ['label' => 'IBAN', 'value' => ['X1']],
            ]),
        ];
        yield 'line that is not an array' => [static fn(): Checkout => Checkout::instructions(['IBAN X1'])];
    }

    #[DataProvider('invalid')]
    public function test_invalid_checkout_is_rejected(callable $make): void
    {
        $this->expectException(InvalidArgumentException::class);

        $make();
    }
}
