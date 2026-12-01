<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Http;

use Flute\Core\Http\Exceptions\ValidationException;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Http\Fixtures\ForbiddenFormRequest;
use Flute\Tests\Unit\Core\Http\Fixtures\NoFlashHttpValidator;
use Flute\Tests\Unit\Core\Http\Fixtures\StoreItemFormRequest;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class FormRequestTest extends FluteTestCase
{
    public function test_valid_input_exposes_only_rule_covered_data(): void
    {
        $request = FluteRequest::create('/items', 'POST', [
            'name' => 'Sword',
            'price' => '12.5',
            'count' => '3',
            'active' => '1',
            'tags' => ['melee', 'rare'],
            'meta' => ['color' => 'red'],
            'not_in_rules' => 'must never leak into validated data',
        ]);

        $formRequest = ( new StoreItemFormRequest($request, new NoFlashHttpValidator()) )->validate();

        self::assertSame(
            [
                'name' => 'Sword',
                'price' => '12.5',
                'count' => '3',
                'active' => '1',
                'tags' => ['melee', 'rare'],
                'meta' => ['color' => 'red'],
            ],
            $formRequest->validated(),
        );
    }

    public function test_dotted_rule_does_not_smuggle_unvalidated_sibling_keys(): void
    {
        $request = FluteRequest::create('/items', 'POST', [
            'name' => 'Sword',
            'price' => '12.5',
            'count' => '3',
            'active' => '1',
            'tags' => ['melee'],
            'meta' => ['color' => 'red', 'is_admin' => '1', 'discount' => '100'],
        ]);

        $formRequest = ( new StoreItemFormRequest($request, new NoFlashHttpValidator()) )->validate();

        self::assertSame(
            ['color' => 'red'],
            $formRequest->validated()['meta'],
            'Only the rule-covered dotted path may appear in validated() — siblings are unvalidated client input.',
        );
    }

    public function test_typed_accessors_cast_validated_values(): void
    {
        $request = FluteRequest::create('/items', 'POST', [
            'name' => 'Sword',
            'price' => '12.5',
            'count' => '3',
            'active' => 'true',
            'tags' => ['melee', 'rare'],
            'meta' => ['color' => 'red'],
        ]);

        $formRequest = ( new StoreItemFormRequest($request, new NoFlashHttpValidator()) )->validate();

        self::assertSame('Sword', $formRequest->string('name'));
        self::assertSame(3, $formRequest->int('count'));
        self::assertSame(12.5, $formRequest->float('price'));
        self::assertTrue($formRequest->bool('active'));
        self::assertSame(['melee', 'rare'], $formRequest->array('tags'));
        self::assertSame('red', $formRequest->string('meta.color'));
    }

    public function test_typed_accessors_fall_back_to_defaults_for_uncovered_keys(): void
    {
        $request = FluteRequest::create('/items', 'POST', [
            'name' => 'Sword',
            'price' => '1',
            'count' => '1',
            'active' => '1',
            'tags' => ['x'],
            'meta' => ['color' => 'red'],
            'not_in_rules' => '42',
        ]);

        $formRequest = ( new StoreItemFormRequest($request, new NoFlashHttpValidator()) )->validate();

        self::assertSame('fallback', $formRequest->string('not_in_rules', 'fallback'));
        self::assertSame(7, $formRequest->int('not_in_rules', 7));
        self::assertSame(1.5, $formRequest->float('not_in_rules', 1.5));
        self::assertFalse($formRequest->bool('not_in_rules'));
        self::assertSame(['d'], $formRequest->array('not_in_rules', ['d']));
    }

    public function test_invalid_input_throws_validation_exception_with_field_errors(): void
    {
        $request = FluteRequest::create('/items', 'POST', [
            'price' => '12.5',
            'count' => '3',
            'active' => '1',
            'tags' => ['melee'],
            'meta' => ['color' => 'red'],
        ]);

        $formRequest = new StoreItemFormRequest($request, new NoFlashHttpValidator());

        try {
            $formRequest->validate();
            self::fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $exception) {
            self::assertSame(['name' => ['Name is required']], $exception->getErrors());
        }
    }

    public function test_authorize_false_throws_403_http_exception_before_validation(): void
    {
        $request = FluteRequest::create('/items', 'POST', ['name' => 'Sword']);
        $formRequest = new ForbiddenFormRequest($request, new NoFlashHttpValidator());

        try {
            $formRequest->validate();
            self::fail('Expected HttpException was not thrown.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
    }
}
