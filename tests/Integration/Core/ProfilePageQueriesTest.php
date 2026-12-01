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

/** A profile page reads the account it shows once, however many parts of the page ask for it. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ProfilePageQueriesTest extends IntegrationTestCase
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

    public function test_the_shown_account_is_read_once(): void
    {
        $app = $this->bootApp('/profile/1');
        $app->get(DatabaseConnection::class)->getOrm();
        $subject = $this->account(0);
        $this->actAs($this->account(0));

        $queries = $this->queriesOf(static function () use ($app, $subject): void {
            $request = FluteRequest::create('/profile/' . $subject->id, 'GET');
            $app->bind(FluteRequest::class, $request);
            $response = $app->get(RouterInterface::class)->dispatch($request);
            self::assertSame(200, $response->getStatusCode());
        });

        self::assertCount(1, self::accountReads($queries));
    }

    public function test_an_account_that_is_not_there_is_asked_for_once(): void
    {
        $app = $this->bootApp('/profile/1');
        $app->get(DatabaseConnection::class)->getOrm();

        $queries = $this->queriesOf(static function (): void {
            self::assertNull(user()->get(2_000_000_000));
            self::assertNull(user()->get(2_000_000_000));
            self::assertNull(user()->find(2_000_000_001));
            self::assertNull(user()->find(2_000_000_001));
        });

        self::assertCount(2, self::accountReads($queries));
    }

    /**
     * @param list<string> $queries
     *
     * @return list<string> reads of one account by its id
     */
    private static function accountReads(array $queries): array
    {
        return array_values(array_filter(
            $queries,
            static fn(string $sql): bool => (
                preg_match('/FROM `\w*users` AS `user`\s+WHERE `user`\.`id` = /', $sql) === 1
            ),
        ));
    }
}
