<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Validator;

use ArrayObject;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\Validator\Fixtures\NoFlashConditionalValidator;

final class ValidatorRuleInputsTest extends FluteTestCase
{
    private const MESSAGES = [
        'datetime' => 'x',
        'contains' => 'x',
        'required' => 'x',
        'integer' => 'x',
        'greater-than' => 'x',
    ];

    public function test_gt_compares_with_a_number_and_checks_zero(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertTrue($validator->validate(['amount' => '5'], ['amount' => 'numeric|gt:0'], self::MESSAGES));
        self::assertFalse($validator->validate(['amount' => '-5'], ['amount' => 'numeric|gt:0'], self::MESSAGES));
        self::assertFalse($validator->validate(['amount' => '0'], ['amount' => 'numeric|gt:0'], self::MESSAGES));
        self::assertFalse($validator->validate(['a' => '0', 'b' => '1'], ['a' => 'greater-than:b'], self::MESSAGES));
    }

    public function test_url_accepts_only_web_addresses(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertTrue($validator->validate(['u' => 'https://example.com/a?b=1'], ['u' => 'url'], ['url' => 'x']));
        self::assertTrue($validator->validate(['u' => 'HTTP://example.com'], ['u' => 'url'], ['url' => 'x']));
        self::assertFalse($validator->validate(['u' => 'javascript://%0Aalert(1)'], ['u' => 'url'], ['url' => 'x']));
        self::assertFalse($validator->validate(['u' => 'data://text/html,x'], ['u' => 'url'], ['url' => 'x']));
    }

    public function test_is_checks_a_php_type_and_refuses_an_unknown_one(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertTrue($validator->validate(['n' => [1]], ['n' => 'is:array'], ['is' => 'x']));
        self::assertFalse($validator->validate(['n' => 'a'], ['n' => 'is:array'], ['is' => 'x']));

        $this->expectException(\InvalidArgumentException::class);
        $validator->validate(['n' => 'a'], ['n' => 'is:debug'], ['is' => 'x']);
    }

    public function test_an_unknown_rule_is_not_skipped_silently(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertTrue($validator->validate(['ips' => '1.1.1.1'], ['ips' => 'nullable|array-implode']));

        $this->expectException(\InvalidArgumentException::class);
        $validator->validate(['amount' => '-5'], ['amount' => 'numeric|gtt:0'], self::MESSAGES);
    }

    public function test_bounds_reject_what_is_not_a_number(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertFalse($validator->validate(['n' => 'abc'], ['n' => 'min:1'], ['min' => 'x']));
        self::assertFalse($validator->validate(['n' => ['5']], ['n' => 'gt:0'], self::MESSAGES));
        self::assertTrue($validator->validate(['n' => '10'], ['n' => 'min:2|max:10'], ['min' => 'x', 'max' => 'x']));
    }

    public function test_string_lengths_count_characters(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertTrue($validator->validate(['s' => 'Привет'], ['s' => 'max-str-len:6'], ['max-str-len' => 'x']));
        self::assertFalse($validator->validate(['s' => 'Привет'], ['s' => 'min-str-len:7'], ['min-str-len' => 'x']));
    }

    public function test_in_compares_text_strictly(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertFalse($validator->validate(['r' => true], ['r' => 'in:admin,user'], ['in' => 'x']));
        self::assertFalse($validator->validate(['r' => ['admin']], ['r' => 'in:admin,user'], ['in' => 'x']));
        self::assertTrue($validator->validate(['r' => 1], ['r' => 'in:0,1'], ['in' => 'x']));
        self::assertTrue($validator->validate(
            ['kind' => true],
            ['note' => 'required-if:kind,other'],
            ['required-if' => 'x'],
        ));
        self::assertFalse($validator->validate(
            ['kind' => 'other'],
            ['note' => 'required-if:kind,other'],
            ['required-if' => 'x'],
        ));
    }

    public function test_db_rules_reject_a_list_without_querying(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertFalse($validator->validate(['email' => ['a@b.c']], ['email' => 'unique:users'], ['unique' => 'x']));
        self::assertFalse($validator->validate(['id' => ['1']], ['id' => 'exists:users,id'], ['exists' => 'x']));
    }

    public function test_mimes_does_not_let_a_sniffed_type_excuse_the_extension(): void
    {
        $validator = new NoFlashConditionalValidator();
        $upload = new class {
            public function getMimeType(): string
            {
                return 'image/gif';
            }

            public function getClientOriginalName(): string
            {
                return 'shell.php';
            }
        };

        self::assertFalse($validator->validate(['f' => $upload], ['f' => 'mimes:gif'], ['mimes' => 'x']));
        self::assertTrue($validator->validate(['f' => 'photo.jpeg'], ['f' => 'mimes:jpg'], ['mimes' => 'x']));
    }

    public function test_datetime_with_format_accepts_a_matching_value(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertTrue($validator->validate(
            ['at' => '2026-10-16 10:00'],
            ['at' => 'datetime:Y-m-d H:i'],
            self::MESSAGES,
        ));
        self::assertFalse($validator->validate(
            ['at' => '2026-13-45 10:00'],
            ['at' => 'datetime:Y-m-d H:i'],
            self::MESSAGES,
        ));
    }

    public function test_contains_rejects_a_countable_object_instead_of_crashing(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertFalse($validator->validate(
            ['tags' => new ArrayObject(['a'])],
            ['tags' => 'contains:a'],
            self::MESSAGES,
        ));
        self::assertTrue($validator->validate(['tags' => ['a', 'b']], ['tags' => 'contains:a'], self::MESSAGES));
    }

    public function test_required_treats_an_empty_countable_as_missing(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertFalse($validator->validate(['tags' => new ArrayObject()], ['tags' => 'required'], self::MESSAGES));
        self::assertTrue($validator->validate(
            ['tags' => new ArrayObject(['a'])],
            ['tags' => 'required'],
            self::MESSAGES,
        ));
    }

    public function test_rules_on_numeric_keys_report_errors(): void
    {
        $validator = new NoFlashConditionalValidator();

        self::assertFalse($validator->validate(['x', 2], ['*' => 'integer', 0 => 'integer'], self::MESSAGES));
        self::assertTrue($validator->getErrors()->has('0'));
    }
}

namespace Flute\Core\Validator;

if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
    /** Global helpers are not loaded in a unit run; a test run counts as debug. */
    function is_debug(): bool
    {
        return !function_exists('is_debug') || \is_debug();
    }
}
