<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\UserActionLog;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Tests\Support\FluteTestCase;

/**
 * Entity accessors return their empty shape for a null payload; corrupt JSON is degraded earlier, in the typecast.
 */
final class JsonBackedEntityAccessorsTest extends FluteTestCase
{
    public function test_database_connection_mod_alias_maps_to_integration(): void
    {
        $connection = new DatabaseConnection();
        $connection->integration = 'sourcebans';

        self::assertTrue(isset($connection->mod));
        self::assertSame('sourcebans', $connection->mod);

        $connection->mod = 'cs2stats';

        self::assertSame('cs2stats', $connection->integration);
        self::assertSame('cs2stats', $connection->mod);
    }

    public function test_database_connection_mod_alias_works_through_cycle_proxy(): void
    {
        $connection = new class() extends DatabaseConnection {
            use \Cycle\ORM\Mapper\Proxy\EntityProxyTrait;
        };
        $connection->__cycle_orm_rel_map = $this->emptyCycleRelationMap();
        $connection->__cycle_orm_relation_props =
            new \Cycle\ORM\Mapper\Proxy\Hydrator\PropertyMap(DatabaseConnection::class, []);
        $connection->integration = 'sourcebans';

        self::assertSame('sourcebans', $connection->mod);

        $connection->mod = 'cs2stats';

        self::assertSame('cs2stats', $connection->integration);
    }

    private function emptyCycleRelationMap(): \Cycle\ORM\RelationMap
    {
        $reflection = new \ReflectionClass(\Cycle\ORM\RelationMap::class);
        $map = $reflection->newInstanceWithoutConstructor();

        foreach (['innerRelations', 'dependencies', 'slaves', 'embedded'] as $propertyName) {
            $property = $reflection->getProperty($propertyName);
            $property->setValue($map, []);
        }

        return $map;
    }

    public function test_array_accessors_return_empty_for_a_null_payload(): void
    {
        $connection = new DatabaseConnection();
        $connection->additional = null;
        self::assertSame([], $connection->getAdditional());

        $invoice = new PaymentInvoice();
        $invoice->additional = null;
        self::assertSame([], $invoice->getAdditional());

        $history = new BalanceHistory();
        $history->additional = null;
        self::assertNull($history->getAdditional());
        self::assertSame([], $history->getMeta()->toArray());

        $log = new UserActionLog();
        $log->data = null;
        self::assertNull($log->getData());

        $social = new UserSocialNetwork();
        $social->additional = null;
        self::assertNull($social->getAdditional());
    }

    public function test_social_network_settings_ignore_malformed_shapes(): void
    {
        $network = new SocialNetwork();

        // Corrupt JSON arrives as [] from the typecast.
        $network->settings = [];
        self::assertSame([], $network->getSettings());
        self::assertNull($network->getProxy());
        self::assertSame([], $network->getCurlProxyOptions());

        $network->settings = [
            'keys' => 'not-an-array',
            'client_id' => 'visible',
            'proxy' => ['bad'],
        ];

        self::assertSame(['client_id' => 'visible', 'proxy' => ['bad']], $network->getSettings());
        self::assertNull($network->getProxy());
    }
}
