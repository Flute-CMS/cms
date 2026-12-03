<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Moderation\ContentGate;
use Flute\Core\Moderation\Exceptions\ContentBlockedException;
use Flute\Core\Moderation\Exceptions\ContentRateLimitedException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\WriteRestrictions;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContentGateTest extends IntegrationTestCase
{
    use ModerationHarness;

    public function test_a_restriction_of_the_scope_stops_the_text_and_another_scope_passes(): void
    {
        $app = $this->boot();
        $gate = $app->get(ContentGate::class);
        $user = $this->account(0);
        $app->get(WriteRestrictions::class)->restrict($user, 'example', new DateTimeImmutable('+1 hour'), 'GATE');

        try {
            $gate->admit($user, 'example', 'hello');
            self::fail('a restricted author was let through');
        } catch (WriteRestrictedException $e) {
            self::assertStringContainsString('GATE', $e->getMessage());
        }
        self::assertSame('hello', $gate->admit($user, 'other', "  hello\u{0007} "));
    }

    public function test_words_block_or_mask_and_name_the_field(): void
    {
        $app = $this->boot();
        config()->set('moderation.filter_block', "плохое\nspam*");
        config()->set('moderation.filter_mask', 'дурак');
        $gate = $app->get(ContentGate::class);
        $user = $this->account(0);

        try {
            $gate->admitMany($user, 'example', ['title' => 'fine', 'body' => 'buy SPAMMER stuff']);
            self::fail('a blocked word passed');
        } catch (ContentBlockedException $e) {
            self::assertSame('body', $e->field);
            self::assertSame('SPAMMER', $e->word);
        }
        self::assertSame(['a' => 'ты *****', 'b' => 'ok'], $gate->admitMany($user, 'example', [
            'a' => 'ты дурак',
            'b' => 'ok',
        ]));

        $moderator = $this->account(10, WriteRestrictions::PERMISSION);
        self::assertSame('плохое', $gate->admit($moderator, 'example', 'плохое'), 'a moderator is filtered');
    }

    public function test_the_pace_is_spent_once_per_write_and_a_moderator_is_exempt(): void
    {
        $app = $this->boot();
        config()->set('moderation.rate_per_minute', 2);
        config()->set('moderation.filter_block', 'nope');
        $gate = $app->get(ContentGate::class);
        $user = $this->account(0);

        $gate->admitMany($user, 'example', ['a' => 'one', 'b' => 'two', 'c' => 'three']);
        try {
            $gate->admit($user, 'example', 'nope');
        } catch (ContentBlockedException) {
            // @mago-expect lint:no-empty-catch-clause — a refused text does not spend the pace
        }
        $gate->admit($user, 'example', 'second');
        try {
            $gate->admit($user, 'example', 'third');
            self::fail('the third text in a minute passed');
        } catch (ContentRateLimitedException $e) {
            self::assertGreaterThan(0, $e->seconds);
        }
        self::assertSame('elsewhere', $gate->admit($user, 'other', 'elsewhere'), 'the pace is per scope');
        self::assertSame('own pace', $gate->admit($user, 'example', 'own pace', paced: false), 'a self-paced scope');
        try {
            $gate->admit($user, 'example', 'nope', paced: false);
            self::fail('a self-paced scope skipped the words');
        } catch (ContentBlockedException) {
            $this->addToAssertionCount(1);
        }

        $moderator = $this->account(10, WriteRestrictions::PERMISSION);
        for ($i = 0; $i < 4; $i++) {
            $gate->admit($moderator, 'example', 'again');
        }
        $this->addToAssertionCount(1);
    }

    protected function tearDown(): void
    {
        try {
            db()->delete('user_write_restrictions')->where('scope', 'example')->run();
            $this->dropCreated();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'cleanup: ' . $e->getMessage() . PHP_EOL);
        }
        parent::tearDown();
    }

    private function boot(): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();

        return $app;
    }
}
