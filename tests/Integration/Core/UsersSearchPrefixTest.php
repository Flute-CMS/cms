<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\SearchProviders\UsersSearchProvider;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Moderation\ModerationHarness;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UsersSearchPrefixTest extends IntegrationTestCase
{
    use ModerationHarness;

    protected function tearDown(): void
    {
        $this->dropCreated();
        parent::tearDown();
    }

    public function test_site_search_finds_an_account_by_the_start_of_its_name_only(): void
    {
        $this->bootApp();
        $tag = 'Zq' . bin2hex(random_bytes(3));
        $user = $this->account(0);
        $user->name = $tag . ' Seam';
        $user->saveOrFail();
        $provider = new UsersSearchProvider();
        $found = static fn(string $q): array => array_map(
            static fn($result): string => (string) $result->title,
            $provider->search(new SearchQuery($q, $q, mb_strtolower($q), 10)),
        );

        self::assertSame([$tag . ' Seam'], $found($tag));
        self::assertSame([], $found(substr($tag, 2)), 'the middle of a name is no match');
        self::assertSame([], $found('%' . substr($tag, 2)), 'a typed wildcard is a literal');
    }
}
