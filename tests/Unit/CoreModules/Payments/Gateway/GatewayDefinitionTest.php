<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\PaymentMethod;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;

final class GatewayDefinitionTest extends FluteTestCase
{
    public function test_defaults(): void
    {
        $definition = GatewayDefinition::make('ExampleGateway');

        self::assertSame('ExampleGateway', $definition->id);
        self::assertSame('ExampleGateway', $definition->name);
        self::assertSame('examplegateway', $definition->i18nDomain);
        self::assertSame('OK', $definition->ackBody);
        self::assertSame(200, $definition->ackStatus);
        self::assertSame('text/plain', $definition->ackContentType);
        self::assertTrue($definition->testMode);
        self::assertFalse($definition->allowsGet);
        self::assertFalse($definition->parsesReturn);
        self::assertNull($definition->invoiceTtlMinutes);
        self::assertTrue($definition->supportsCurrency('JPY'));
        self::assertSame([5, 0], [$definition->pollMinutes, $definition->reversalPollDays]);
        self::assertSame(0, $definition->uniqueIdTail);
        self::assertFalse($definition->keyedTestMode);
        self::assertFalse($definition->staffReview);
        self::assertFalse($definition->openAmount);
        self::assertFalse($definition->startCurrency);
        self::assertNull($definition->logo);
        self::assertNull($definition->docs);
    }

    public function test_out_of_range_timings_are_clamped(): void
    {
        $definition = GatewayDefinition::make('Demo');

        self::assertSame(1, $definition->invoiceTtl(0)->invoiceTtlMinutes);
        self::assertSame(1, $definition->invoiceTtl(1)->invoiceTtlMinutes);
        self::assertSame([1, 0], [
            $definition->pollEvery(0, -1)->pollMinutes,
            $definition->pollEvery(0, -1)->reversalPollDays,
        ]);
        self::assertSame([1, 0], [$definition->pollEvery(1)->pollMinutes, $definition->pollEvery(1)->reversalPollDays]);
    }

    public function test_keys_decide_test_mode_and_the_start_currency_is_charged(): void
    {
        $keyed = GatewayDefinition::make('Demo')->testModeByKeys();

        self::assertTrue($keyed->keyedTestMode);
        self::assertFalse($keyed->testMode);
        self::assertTrue(GatewayDefinition::make('Demo')->chargesStartCurrency()->startCurrency);
    }

    public function test_currencies_and_fields_come_out_as_lists(): void
    {
        $definition = GatewayDefinition::make('Demo')
            ->currencies(' usd ', 'RUB', 'USD', 'eur')
            ->fields(...['purse' => Field::text('purse'), 'secret' => Field::secret('secret')]);

        self::assertSame(['USD', 'RUB', 'EUR'], $definition->currencies);
        self::assertSame([0, 1], array_keys($definition->fields));
        self::assertSame(['max:20'], Field::text('phone')->rules(...['length' => 'max:20'])->rules);
    }

    public function test_builder_collects_everything_and_never_mutates(): void
    {
        $base = GatewayDefinition::make('Demo');
        $full = $base
            ->name('Demo pay')
            ->logo('Resources/logo.svg')
            ->docs('https://example.test/keys')
            ->currencies('rub', 'USD', 'usd')
            ->methods('card', 'sbp')
            ->fields(Field::text('purse')->required(), Field::secret('secretKey')->required())
            ->payerFields(Field::text('phone')->required()->rules('max:20'))
            ->withoutTestMode()
            ->ack('YES', 201, 'text/html')
            ->acceptsGet()
            ->handlesReturn()
            ->invoiceTtl(30)
            ->pollEvery(10, 3)
            ->i18n('demo_pay');

        self::assertSame('Demo', $base->name);
        self::assertFalse($base->allowsGet);

        self::assertSame('Demo pay', $full->name);
        self::assertSame('Resources/logo.svg', $full->logo);
        self::assertSame('https://example.test/keys', $full->docs);
        self::assertSame(['RUB', 'USD'], $full->currencies);
        self::assertTrue($full->supportsCurrency('usd'));
        self::assertFalse($full->supportsCurrency('EUR'));
        self::assertSame(['card', 'sbp'], $full->methods);
        self::assertSame(['purse', 'secretKey'], array_map(static fn(Field $f): string => $f->key, $full->fields));
        self::assertSame(Field::SECRET, $full->fields[1]->type);
        self::assertTrue($full->fields[1]->required);
        self::assertSame(['max:20'], $full->payerFields[0]->rules);
        self::assertFalse($full->testMode);
        self::assertSame(['YES', 201, 'text/html'], [$full->ackBody, $full->ackStatus, $full->ackContentType]);
        self::assertTrue($full->allowsGet);
        self::assertTrue($full->parsesReturn);
        self::assertSame(30, $full->invoiceTtlMinutes);
        self::assertSame([10, 3], [$full->pollMinutes, $full->reversalPollDays]);
        self::assertSame('demo_pay', $full->i18nDomain);
        self::assertSame([], $full->anyCurrency()->currencies);
    }

    public function test_field_modifiers_return_copies(): void
    {
        $field = Field::select('mode', ['a' => 'demo.mode.a']);
        $required = $field->required()->default('a');

        self::assertFalse($field->required);
        self::assertTrue($required->required);
        self::assertSame('a', $required->default);
        self::assertSame(['a' => 'demo.mode.a'], $required->options);
        self::assertSame(Field::TOGGLE, Field::toggle('on')->type);
        self::assertSame(Field::NUMBER, Field::number('n')->type);
    }

    public function test_invalid_id_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GatewayDefinition::make('example gateway/../x');
    }

    public function test_too_long_id_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GatewayDefinition::make(str_repeat('a', 33));
    }

    public function test_invalid_currency_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GatewayDefinition::make('Demo')->currencies('RUBLES');
    }

    public function test_duplicate_setting_keys_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GatewayDefinition::make('Demo')->fields(Field::text('key'), Field::secret('key'));
    }

    public function test_methods_keep_wizard_kinds_apart_from_preselectable_methods(): void
    {
        $definition = GatewayDefinition::make('Demo')->methods(
            'card',
            'sbp',
            PaymentMethod::make('bank_card', 'Card')->limits('10', '500.50')->currencies('rub'),
            PaymentMethod::make('sbp', 'SBP'),
        );

        self::assertSame(['card', 'sbp'], $definition->methods);
        self::assertSame(
            ['bank_card', 'sbp'],
            array_map(static fn(PaymentMethod $m): string => $m->id, $definition->paymentMethods),
        );
        $card = $definition->paymentMethod('bank_card');
        self::assertNotNull($card);
        self::assertTrue($card->supportsCurrency('RUB'));
        self::assertFalse($card->supportsCurrency('USD'));
        self::assertFalse($card->admits('9.99'));
        self::assertTrue($card->admits(10));
        self::assertTrue($card->admits('500.50'));
        self::assertFalse($card->admits('500.51'));
        self::assertNull($definition->paymentMethod('nope'));
    }

    public function test_a_method_reads_currency_codes_in_any_spelling_once(): void
    {
        $method = PaymentMethod::make('bank_card', 'Card')->currencies(' rub ', 'RUB', 'usd', 'eur');

        self::assertSame(['RUB', 'USD', 'EUR'], $method->currencies);
        self::assertTrue($method->supportsCurrency('rub'));
    }

    public function test_the_owners_order_wins_and_unknown_or_foreign_ids_drop_out(): void
    {
        $declared = [PaymentMethod::make('a', 'A'), PaymentMethod::make('b', 'B'), PaymentMethod::make('c', 'C')];

        $picked = PaymentMethods::pick($declared, ['c', 'x', 7, 'a', 'c']);

        self::assertSame(['c', 'a'], array_map(static fn(PaymentMethod $m): string => $m->id, $picked));
        self::assertSame([], PaymentMethods::pick($declared, []));
    }

    public function test_a_method_declared_twice_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        GatewayDefinition::make('Demo')->methods(PaymentMethod::make('sbp', 'A'), PaymentMethod::make('sbp', 'B'));
    }

    public function test_invalid_method_id_and_limit_are_rejected(): void
    {
        foreach ([
            static fn() => PaymentMethod::make('Bank Card', 'x'),
            static fn() => PaymentMethod::make('bank card', 'x'),
            static fn() => Field::text('purse key'),
            static fn() => Field::text('-purse'),
            static fn() => PaymentMethod::make('a', 'x')->limits('1e3'),
        ] as $bad) {
            try {
                $bad();
                self::fail('accepted');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
