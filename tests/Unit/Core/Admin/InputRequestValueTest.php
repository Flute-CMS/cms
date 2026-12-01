<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Platform\Fields\Input;
use Flute\Tests\Support\FluteTestCase;

final class InputRequestValueTest extends FluteTestCase
{
    public function test_input_value_preserves_zero_string_from_request(): void
    {
        $input = new TestableInput(['sort' => '0']);
        $input->name('sort')->value('fallback');

        self::assertSame('0', $input->get('value'));
    }

    public function test_disable_from_request_keeps_explicit_value(): void
    {
        $input = new TestableInput(['sort' => '0']);
        $input->name('sort')->disableFromRequest()->value('fallback');

        self::assertSame('fallback', $input->get('value'));
    }
}

final class TestableInput extends Input
{
    /**
     * @param array<string, mixed> $requestInput
     */
    public function __construct(
        private readonly array $requestInput,
    ) {
        parent::__construct();
    }

    protected function requestInput(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->requestInput) ? $this->requestInput[$name] : $default;
    }
}
