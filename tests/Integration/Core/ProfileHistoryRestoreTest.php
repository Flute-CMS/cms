<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** «Back» to a profile tab restores the whole page; a tab switch still gets only the tab. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfileHistoryRestoreTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                $this->dropCreated();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_history_restore_gets_the_full_page(): void
    {
        $body = $this->tab(['HTTP_HX_REQUEST' => 'true', 'HTTP_HX_HISTORY_RESTORE_REQUEST' => 'true']);

        self::assertStringContainsString('data-ui-tabs="profile-tabs"', $body);
    }

    public function test_a_tab_switch_gets_the_tab_alone(): void
    {
        $body = $this->tab(['HTTP_HX_REQUEST' => 'true']);

        self::assertStringNotContainsString('data-ui-tabs="profile-tabs"', $body);
    }

    /** @param array<string, string> $server */
    private function tab(array $server): string
    {
        $app = $this->bootApp('/profile/1');
        $app->get(DatabaseConnection::class)->getOrm();
        $subject = $this->account(0);
        $this->actAs($subject);

        $request = FluteRequest::create('/profile/' . $subject->id, 'GET', ['tab' => 'overview'], [], [], $server);
        $app->bind(FluteRequest::class, $request);
        $response = $app->get(RouterInterface::class)->dispatch($request);
        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getContent();
    }
}
