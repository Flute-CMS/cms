<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Controllers;

use Flute\Admin\Packages\Server\Support\PanelMatchHint;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

/**
 * Loaded after the servers list renders: matching asks the panel API, which must not hold the page.
 */
final class ServerPanelHintController extends BaseController
{
    public function show(): Response
    {
        $found = OnboardingState::hintOpen('servers-panel-match') ? PanelMatchHint::find() : null;
        if ($found === null) {
            return response()->make('');
        }

        return response()->make(AdminUI::renderer()->render(Schema::make([
            Component::make('hint', 'servers-panel-match')
                ->props([
                    'key' => 'servers-panel-match',
                    'icon' => 'sl.linear.server',
                    'text' => __('admin-server.hints.panel_match', [
                        '%panel%' => $found['panel']->name,
                        '%count%' => $found['count'],
                    ]),
                ])
                ->children([
                    Component::make('button')->props([
                        'label' => 'admin-server.hints.panel_match_action',
                        'variant' => 'secondary',
                        'href' => (string) url('/admin/servers/import?step=stored&connection=' . $found['panel']->id),
                    ]),
                ]),
        ])));
    }
}
