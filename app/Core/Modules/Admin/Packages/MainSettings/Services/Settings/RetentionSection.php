<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsSection;

/**
 * How long journals and personal traces are kept before the daily cleanup (config/retention.php).
 */
final class RetentionSection extends SectionProvider
{
    private const DAYS = [14 => 'd14', 30 => 'd30', 90 => 'd90', 180 => 'd180', 365 => 'd365', 730 => 'd730'];

    protected function sectionId(): string
    {
        return 'retention';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.history', 92)->navGroup(self::N . 'advanced');
    }

    protected function definitions(): array
    {
        return [
            $this->days('audit_days', 'journals', 180),
            $this->days('payment_events_days', 'journals', 90),
            $this->days('payment_rejected_days', 'journals', 14)->advanced(),
            $this->days('command_deliveries_days', 'journals', 90),
            $this->days('notifications_days', 'journals', 90),
            $this->days('notifications_unread_days', 'journals', 180),
            $this->days('player_sessions_days', 'play', 90),
            $this->days('player_daily_days', 'play', 400),
            $this->days('server_history_days', 'play', 30),
            $this->days('ai_material_days', 'ai_review', 30),
            $this->days('ai_finding_ttl_days', 'ai_review', 14),
            $this->days('outbox_days', 'journals', 30)->advanced(),
            $this->days('queue_days', 'journals', 30)->advanced(),
        ];
    }

    private function days(string $key, string $group, int $default): SettingDefinition
    {
        return $this
            ->defG('retention.' . $key)
            ->input('retention_' . $key)
            ->group(self::G . 'retention_' . $group)
            ->control('select')
            ->options($this->presets('retention.' . $key, self::DAYS, 'days', $default))
            ->props(['allowEmpty' => false])
            ->label(self::L . 'retention_' . $key)
            ->help(self::H . 'retention_' . $key)
            ->default((string) $default);
    }
}
