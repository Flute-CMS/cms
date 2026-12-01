<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\ConditionGroup;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Database\Entities\RedirectCondition;
use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Response;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RedirectPageCacheTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        foreach (Redirect::query()->where('fromUrl', 'like', '/zz-cache-%')->fetchAll() as $rule) {
            $rule->delete();
        }
        cache()->delete('flute.redirects.all');

        parent::tearDown();
    }

    public function test_a_live_page_with_a_tagged_or_conditional_rule_is_never_stored_in_place_of_the_rule(): void
    {
        $this->bootApp('/');
        ( new Redirect('/zz-cache-promo?utm_campaign=tg', '/zz-shop') )->save();
        $conditional = new Redirect('/zz-cache-новости', '/en/zz-news');
        $group = new ConditionGroup();
        $group->addCondition(new RedirectCondition('cookie:lang', 'en', 'equals'));
        $conditional->addConditionGroup($group);
        $conditional->save();
        cache()->delete('flute.redirects.all');

        $store = new PageCacheStore();
        $page = new Response(str_repeat('<p>live page</p>', 20), 200);
        $stores = static fn(string $uri): bool => $store->shouldStore(FluteRequest::create($uri), $page);

        self::assertFalse($stores('/zz-cache-promo'), 'the untagged visit would be served to the tagged one');
        self::assertFalse(
            $stores('/zz-cache-%D0%BD%D0%BE%D0%B2%D0%BE%D1%81%D1%82%D0%B8'),
            'the first visitor without the cookie',
        );
        self::assertTrue($stores('/zz-cache-other'));
    }
}
