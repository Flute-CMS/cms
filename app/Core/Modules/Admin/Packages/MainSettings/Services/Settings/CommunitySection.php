<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Settings\SettingsSection;

/** The content filter and the staff desk. */
final class CommunitySection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'community';
    }

    protected function section(): SettingsSection
    {
        return $this->makeSection('sl.linear.chat-round-line', 76)->navGroup(self::N . 'features');
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('moderation.reports_enabled')
                ->input('reports_enabled')
                ->group(self::G . 'staff_desk')
                ->control('switch')
                ->label(self::L . 'reports_enabled')
                ->help(self::H . 'reports_enabled')
                ->default(true),
            $this->number('moderation.rate_per_minute', 'content_rate', 'content_filter', 10, 0),
            $this->words('moderation.filter_block', 'filter_block'),
            $this->words('moderation.filter_mask', 'filter_mask'),
            $this->words('moderation.filter_review', 'filter_review'),
            $this->choice('moderation.report_due_hours', 'report_due_hours', 'staff_desk', 24, 'hours', [
                6 => 'h6',
                12 => 'h12',
                24 => 'd1',
                48 => 'd2',
                72 => 'd3',
            ]),
            $this->number('moderation.report_urgent_reporters', 'report_urgent_reporters', 'staff_desk', 3, 2),
            $this->choice('moderation.claim_ttl_minutes', 'claim_ttl_minutes', 'staff_desk', 30, 'minutes', [
                10 => 'm10',
                15 => 'm15',
                30 => 'm30',
                60 => 'h1',
                120 => 'h2',
            ]),
            $this->choice('moderation.poll_seconds', 'staff_poll_seconds', 'staff_desk', 45, 'seconds', [
                0 => 'off',
                15 => 's15',
                30 => 's30',
                45 => 's45',
                60 => 'm1',
                120 => 'm2',
            ])->advanced(),
        ];
    }

    private function number(
        string $key,
        string $name,
        string $group,
        int $default,
        int $min,
    ): \Flute\Admin\UI\Settings\SettingDefinition {
        return $this
            ->defG($key)
            ->input($name)
            ->group(self::G . $group)
            ->control('number')
            ->props(['min' => $min, 'step' => 1])
            ->label(self::L . $name)
            ->help(self::H . $name)
            ->default((string) $default);
    }

    private function words(string $key, string $name): \Flute\Admin\UI\Settings\SettingDefinition
    {
        return $this
            ->defG($key)
            ->input($name)
            ->group(self::G . 'content_filter')
            ->control('textarea')
            ->props(['ai' => false])
            ->label(self::L . $name)
            ->help(self::H . $name)
            ->default('');
    }

    /** @param array<int, string> $presets value => label key under options.duration */
    private function choice(
        string $key,
        string $name,
        string $group,
        int $default,
        string $unit,
        array $presets,
    ): \Flute\Admin\UI\Settings\SettingDefinition {
        return $this
            ->defG($key)
            ->input($name)
            ->group(self::G . $group)
            ->control('select')
            ->options($this->presets($key, $presets, $unit, $default))
            ->props(['allowEmpty' => false])
            ->label(self::L . $name)
            ->help(self::H . $name)
            ->default((string) $default);
    }
}
