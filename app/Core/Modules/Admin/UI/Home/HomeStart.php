<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Flute\Admin\Packages\Search\Services\AdminActionsRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Onboarding\ShellOnboarding;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;

/** The top of the home: the next setup step while setup is unfinished, and the actions an owner starts most days with. */
final class HomeStart
{
    private const MAX_ACTIONS = 6;

    public static function component(PageContext $ctx): ?Component
    {
        $can = static fn(string $cap): bool => $ctx->can($cap);
        $actions = array_slice(AdminActionsRegistry::home($can), 0, self::MAX_ACTIONS);

        try {
            $setup = app(ShellOnboarding::class)->setup($can, OnboardingState::seen(user()->getCurrentUser()));
        } catch (\Throwable) {
            $setup = null;
        }
        if (( $setup['next'] ?? null ) === null) {
            $setup = null;
        }

        return (
            $setup === null && $actions === []
                ? null
                : Component::make('home-start', 'home-start')->props(['setup' => $setup, 'actions' => $actions])
        );
    }
}
