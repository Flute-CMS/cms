<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Support;

use Flute\Core\Database\Entities\Page;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Throwable;

/**
 * Whether a guest following a redirect lands on a page. External targets are never checked.
 */
final class RedirectTargetCheck
{
    public const MISSING = 'target_missing';
    public const DRAFT = 'target_draft';

    private ?UrlMatcher $matcher = null;

    public function __construct(
        private readonly SlugMap $slugs = new SlugMap(),
    ) {
    }

    public function issueFor(string $to): ?string
    {
        if (!str_starts_with($to, '/') || str_starts_with($to, '//')) {
            return null;
        }

        $path = (string) strtok(RedirectsListener::decoded($to), '?#');

        try {
            // A chain hop is judged at its own row; the loop check covers chains that never land.
            if (Page::findOne(['route' => $path]) !== null || Redirect::findOne(['fromUrl' => $path]) !== null) {
                return null;
            }

            $route = $this->matcher()->match($path)['_route'] ?? null;
        } catch (ExceptionInterface) {
            return self::MISSING;
        } catch (Throwable) {
            return null;
        }

        if ($route !== 'sections.fallback') {
            return null;
        }

        $slug = trim($path, '/');

        if ($this->slugs->resolve($slug) !== null) {
            return null;
        }

        return $this->slugs->draftOnly($slug) !== null ? self::DRAFT : self::MISSING;
    }

    private function matcher(): UrlMatcher
    {
        return $this->matcher ??= new UrlMatcher(router()->getRoutes(), new RequestContext(method: 'GET'));
    }
}
