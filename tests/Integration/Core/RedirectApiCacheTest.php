<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Api\Resources\Entity\RedirectResource;
use Flute\Core\Database\Entities\Redirect;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A rule written through the REST API takes effect at once: every write drops the cached rule set. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RedirectApiCacheTest extends IntegrationTestCase
{
    private const KEY = 'flute.redirects.all';

    public function test_creating_changing_and_deleting_a_rule_through_the_api_drops_the_cached_rules(): void
    {
        $this->bootApp();
        $resource = new RedirectResource();
        foreach (Redirect::query()->where('fromUrl', '/zz-api-cache')->fetchAll() as $left) {
            $left->delete();
        }

        cache()->set(self::KEY, ['stale' => []], 3600);
        $redirect = new Redirect('', '');
        $resource->hydrate($redirect, ['fromUrl' => '/zz-api-cache', 'toUrl' => '/zz-target']);
        $redirect->saveOrFail();

        try {
            self::assertFalse(cache()->has(self::KEY), 'a created rule waits for the cache to expire');

            cache()->set(self::KEY, ['stale' => []], 3600);
            $found = $resource->findOrFail($redirect->id);
            $resource->hydrate($found, ['toUrl' => '/zz-moved']);
            $found->saveOrFail();
            self::assertFalse(cache()->has(self::KEY), 'a changed rule waits for the cache to expire');
        } finally {
            cache()->set(self::KEY, ['stale' => []], 3600);
            $redirect->delete();
        }

        self::assertFalse(cache()->has(self::KEY), 'a deleted rule waits for the cache to expire');
    }
}
