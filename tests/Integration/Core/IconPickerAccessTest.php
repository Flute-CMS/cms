<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class IconPickerAccessTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected function tearDown(): void
    {
        try {
            $this->dropCreated();
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_signed_in_writer_reads_the_icon_sets_and_nothing_else_of_the_admin_api(): void
    {
        $app = $this->bootApp('/admin/api/icons/all');
        $app->get(DatabaseConnection::class)->getOrm();

        $this->actAs(null);
        self::assertNotSame(200, $this->open($app, '/admin/api/icons/all')->getStatusCode(), 'a guest read the sets');

        $this->actAs($this->account(0));
        self::assertSame(200, $this->open($app, '/admin/api/icons/all')->getStatusCode());
        self::assertSame(
            200,
            $this->open($app, '/admin/api/icons/batch-render?paths[]=sl.linear.folder')->getStatusCode(),
        );
        self::assertNotSame(200, $this->open($app, '/admin/api/icons/packages')->getStatusCode());
        self::assertNotSame(200, $this->open($app, '/admin/api/icons/search?q=folder')->getStatusCode());
    }
}
