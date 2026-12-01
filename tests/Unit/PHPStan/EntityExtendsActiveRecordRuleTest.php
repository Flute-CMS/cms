<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\PHPStan;

use Flute\Tests\PHPStan\Rules\EntityExtendsActiveRecordRule;
use PHPStan\Rules\Rule;

/**
 * @extends FluteRuleTestCase<EntityExtendsActiveRecordRule>
 */
final class EntityExtendsActiveRecordRuleTest extends FluteRuleTestCase
{
    public function test_flags_entity_without_active_record(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/BadEntityFixture.php'], [
            ['Entity Flute\Tests\PHPStan\Fixtures\BadEntityFixture must extend Cycle\ActiveRecord\ActiveRecord.', 9],
        ]);
    }

    public function test_allows_active_record_entity(): void
    {
        $this->analyse([__DIR__ . '/../../PHPStan/Fixtures/GoodEntityFixture.php'], []);
    }

    protected function getRule(): Rule
    {
        return new EntityExtendsActiveRecordRule();
    }
}
