<?php

declare(strict_types = 1);

namespace Flute\Core\Runtime;

/**
 * For a service the container keeps between a worker's requests: tells it that another request has begun, so
 * what it remembered about the last one (draft or live, who was looking) is dropped. The request object is the
 * scope — {@see RequestScope} builds a new one each time — so nothing has to be registered anywhere.
 */
final class RequestMark
{
    /** @var \WeakReference<object>|null */
    private ?\WeakReference $seen = null;

    /** True on the first ask of each request; never outside one (CLI, tests without a container). */
    public function changed(): bool
    {
        try {
            $request = function_exists('request') ? request() : null;
        } catch (\Throwable) {
            $request = null;
        }

        if ($request === null || $this->seen?->get() === $request) {
            return false;
        }

        $this->seen = \WeakReference::create($request);

        return true;
    }
}
