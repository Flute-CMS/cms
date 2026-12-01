<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Hot pivot tables shipped without indexes: each now has a composite index on its FK columns, checked in the real MySQL schema.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PivotIndexesIntegrationTest extends IntegrationTestCase
{
    public function test_hot_pivot_tables_have_composite_fk_indexes(): void
    {
        $db = $this->bootApp()->get(DatabaseManager::class)->database();

        $expected = [
            'api_key_permissions' => ['apiKey_id', 'permission_id'],
            'global_page_block_permissions' => ['globalPageBlock_id', 'permission_id'],
            'promo_code_roles' => ['promoCode_id', 'role_id'],
            'currency_payment_gateways' => ['currency_id', 'paymentGateway_id'],
        ];

        foreach ($expected as $table => $columns) {
            self::assertTrue($db->hasTable($table), "pivot table {$table} is missing");
            self::assertTrue(
                $db->table($table)->hasIndex($columns),
                sprintf('pivot table %s must have a composite index on (%s)', $table, implode(', ', $columns)),
            );
        }
    }
}
