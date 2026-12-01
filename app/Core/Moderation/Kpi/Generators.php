<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Flute\Core\Ai\Generators\AiGenerator;
use Flute\Core\Ai\Generators\AiGenerators;

/** «Flute AI» on the norms screen: a set of norms drafted from the metrics there are. */
final class Generators
{
    public const SCREEN = 'staff_kpi';

    private const T = 'staff_kpi.ai.';

    public static function register(AiGenerators $generators): void
    {
        $generators->register(
            new AiGenerator(
                'staff_kpi.norms',
                self::SCREEN,
                self::T . 'norms.label',
                self::T . 'norms.prompt',
                'Draft norms for the staff groups. Read norms() first (existing norms, metrics usable in conditions with '
                . 'their units, groups) and summary() for what admins reach now. Skip groups that already have a norm on '
                . 'all servers. A norm combines time and quality, never time alone: time on servers in seconds '
                . '(staff.play_seconds, e.g. 7 h = 25200), decisions in queues or punishments, and where both counts exist a share '
                . 'of overturned decisions (per) at most some percent. Use only metric keys norms() lists. Set reward only '
                . 'when the request names an amount, else null; warn = true. save_norm(id = 0, …, active = false) — the '
                . 'admin switches norms on. Finish with a table: group, server, conditions, reward.',
                ['staff_kpi.norms', 'staff_kpi.summary', 'staff_kpi.save_norm'],
                KpiPolicy::MANAGE,
            ),
        );
    }
}
