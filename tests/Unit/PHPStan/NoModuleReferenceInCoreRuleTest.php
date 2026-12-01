<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\PHPStan;

use Flute\Tests\PHPStan\Rules\NoModuleReferenceInCoreRule;
use PHPStan\Rules\Rule;

/**
 * @extends FluteRuleTestCase<NoModuleReferenceInCoreRule>
 */
final class NoModuleReferenceInCoreRuleTest extends FluteRuleTestCase
{
    public function test_flags_code_references_and_class_strings_but_not_prose(): void
    {
        $msg = static fn(string $class): string => sprintf(
            'Core must not reference module class %s — add a seam (event, registry, contract) instead.',
            $class,
        );

        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/app/Core/module-reference.php'], [
            [$msg('Flute\Modules\Shop\Services\CartService'), 8],
            [$msg('Flute\Modules\Shop\Services\OrderService'), 14],
            [$msg('Flute\Modules\Shop\Shop'),               15],
            [$msg('Flute\Modules\Shop\Entities\Order'),     17],
            [$msg('Flute\Modules\Shop\Entities\Order'),     18],
            [$msg('Flute\Modules\Shop\Services\CartService'), 23],
        ]);
    }

    public function test_ignores_files_outside_core(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/route-file.php'], []);
    }

    protected function getRule(): Rule
    {
        return new NoModuleReferenceInCoreRule();
    }
}
