<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Discussion\CommentableRegistry;
use Flute\Core\Discussion\CommentAccess;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Moderation\Reports\ReportRecord;
use Flute\Core\Modules\Announcements\Services\AnnouncementService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The switches an admin flips in settings close the feature at its one gate. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FeatureSwitchesTest extends IntegrationTestCase
{
    public function test_switched_off_features_answer_nothing(): void
    {
        $this->bootApp();
        $viewer = user()->getCurrentUser();

        self::assertNotSame([], app(Reactions::class)->keys(Reactions::COMMENT));

        config()->set('discussion.enabled', false);
        config()->set('discussion.reactions.enabled', false);
        config()->set('moderation.report_urgent_reporters', 7);
        config()->set('app.announcements_enabled', false);

        $type = array_key_first(app(CommentableRegistry::class)->all()) ?? 'none';
        self::assertSame(CommentAccess::None, app(CommentableRegistry::class)->access($viewer, (string) $type, '1'));
        self::assertSame([], app(Reactions::class)->keys(Reactions::COMMENT));
        self::assertSame(7, ReportRecord::urgentReporters());
        self::assertSame(['bar' => null, 'popup' => null], app(AnnouncementService::class)->visible('/', null, []));
    }
}
