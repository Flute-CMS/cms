<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Services\UserNameRenderer;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A name links to a profile only where that profile would open for the visitor. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HiddenProfileLinkTest extends IntegrationTestCase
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

    public function test_a_guest_gets_no_link_to_a_hidden_profile(): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $open = $this->account(0);
        $hidden = $this->account(0);
        $hidden->hidden = true;
        $hidden->saveOrFail();

        $renderer = $app->get(UserNameRenderer::class);

        self::assertNull($hidden->profileUrlForViewer());
        self::assertStringNotContainsString('<a ', $renderer->render($hidden, link: true));
        self::assertNotNull($open->profileUrlForViewer());
        self::assertStringContainsString('<a ', $renderer->render($open, link: true));
    }
}
