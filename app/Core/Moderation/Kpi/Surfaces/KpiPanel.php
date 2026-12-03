<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi\Surfaces;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Moderation\Kpi\Live;
use Flute\Core\Moderation\Kpi\Present;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Contracts\PlayerPanelSection;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Badge;
use Flute\Core\Players\Values\PanelRow;
use Flute\Core\Players\Values\PanelSection;

/** In the player panel of the staff workplace: the running period of a staff member against their norm. */
final class KpiPanel implements PlayerPanelSection
{
    public function provide(Player $player, Actor $viewer): ?PanelSection
    {
        $userId = PlayerService::linkedUser($player)?->id;
        $live = $userId === null ? null : app(Live::class)->of($userId);
        if ($live === null) {
            return null;
        }
        [$tone, $word] = Present::live($live);
        $rows = [new PanelRow((string) __('staff_kpi.panel.now'), '', $word, self::tone($tone))];
        foreach (Present::checks($live['checks']) as $check) {
            $rows[] = new PanelRow(
                $check['label'],
                $check['progress'] === null ? '' : $check['progress'] . ' %',
                $check['now'],
                self::tone($check['ok'] === true ? 'success' : ( $check['ok'] === false ? 'danger' : 'muted' )),
            );
        }
        if (count($rows) === 1) {
            foreach (Present::values($live['values']) as $fact) {
                $rows[] = new PanelRow($fact['label'], '', $fact['value']);
            }
        }

        return new PanelSection(
            'staff_kpi',
            (string) __('staff_kpi.tab'),
            $rows,
            (string) url(route('admin.players.user', ['user' => $userId])),
            30,
        );
    }

    private static function tone(string $tone): string
    {
        return match ($tone) {
            'success' => Badge::TONE_SUCCESS,
            'danger' => Badge::TONE_DANGER,
            'warning' => Badge::TONE_WARNING,
            default => Badge::TONE_NEUTRAL,
        };
    }
}
